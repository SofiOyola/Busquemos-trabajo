<?php

namespace App\Services\Scoring;

use App\Data\VacancyData;
use App\Models\Vacancy;
use App\Models\VacancyEvaluation;
use App\Services\Ai\AiEvaluation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Un solo lugar donde se decide el puntaje de una vacante:
 * COP mensual → filtros F1/F2 (+ P1) → alertas → puntaje A–F → decisión.
 * Lo usan la importación, la evaluación con IA, la corrección manual y "Pegar descripción".
 */
class VacancyScorer
{
    public function __construct(
        private readonly CurrencyConverter $currency,
        private readonly Filters $filters,
        private readonly ScoreCalculator $calculator,
        private readonly AlertDetector $alerts,
    ) {}

    public static function fromConfig(): self
    {
        return new self(CurrencyConverter::fromConfig(), Filters::fromConfig(), ScoreCalculator::fromConfig(), AlertDetector::fromConfig());
    }

    /**
     * Cálculo puro (sin base de datos).
     *
     * @param  array{role: ?int, level: ?int, growth: ?int}|null  $grades
     */
    public function compute(VacancyData $v, ?array $grades = null, ?int $yearsRequired = null, ?CarbonImmutable $now = null): array
    {
        $cop = $this->currency->rangeToCopMonthly($v->salaryMin, $v->salaryMax, $v->currency, $v->salaryPeriod, $v->jobType);

        $reasons = $this->filters->apply($cop, $v->workMode, $v->location)->reasons;
        if ($word = $this->seniorTitleWord($v->title)) {
            $reasons['P1'] = "P1: el cargo dice \"{$word}\" (filtro de relevancia).";
        }

        $alerts = $this->alerts->detect($v, $cop, $v->salaryPeriodInferred, $now);
        $maxYears = (int) config('busquemos.scoring.alerts.max_years_experience_for_junior', 2);
        if ($yearsRequired !== null && $yearsRequired > $maxYears && ! in_array(AlertDetector::MUCH_EXPERIENCE, $alerts, true)) {
            $alerts[] = AlertDetector::MUCH_EXPERIENCE;
        }

        $score = $this->calculator->score(new ScoreInput(
            salaryCopMonth: $cop,
            workMode: $v->workMode,
            gradeRole: $grades['role'] ?? null,
            gradeLevel: $grades['level'] ?? null,
            gradeGrowth: $grades['growth'] ?? null,
            benefits: $v->benefits,
        ));

        return [
            'salary_cop_month' => $cop,
            'passed' => $reasons === [],
            'reasons' => $reasons,
            'alerts' => array_values($alerts),
            'score' => $score,
        ];
    }

    /** Recalcula y guarda con las notas de la evaluación vigente (si las hay). */
    public function rescore(Vacancy $vacancy): VacancyEvaluation
    {
        return DB::transaction(function () use ($vacancy) {
            $current = $vacancy->evaluation()->first();
            $grades = $current && $current->provider !== 'code'
                ? ['role' => $current->grade_role, 'level' => $current->grade_level, 'growth' => $current->grade_growth]
                : null;

            $data = $vacancy->toData(extraBenefits: $current?->benefits ?? []);
            $row = $this->compute($data, $grades, $current?->years_experience_required);

            $vacancy->update([
                'salary_cop_month' => $row['salary_cop_month'],
                'passed_filters' => $row['passed'],
                'discard_reason' => $row['passed'] ? null : implode(' ', $row['reasons']),
                'alerts' => $row['alerts'],
            ]);

            $attrs = $this->evaluationAttributes($row);

            if ($current) {
                $current->update($attrs);

                return $current;
            }

            return VacancyEvaluation::create($attrs + [
                'vacancy_id' => $vacancy->id,
                'provider' => 'code',
                'description_hash' => $vacancy->description_hash,
                'benefits' => $vacancy->benefits,
                'is_current' => true,
            ]);
        });
    }

    /**
     * Guarda la evaluación de la IA. Solo completa datos que la fuente no traía:
     * nunca reemplaza un salario o una modalidad publicados por la fuente.
     */
    public function applyAi(Vacancy $vacancy, AiEvaluation $ai, string $hash): VacancyEvaluation
    {
        return DB::transaction(function () use ($vacancy, $ai, $hash) {
            $fill = [];
            $sourceHasSalary = $vacancy->salary_min !== null || $vacancy->salary_max !== null;
            if (! $sourceHasSalary && ($ai->salaryMin !== null || $ai->salaryMax !== null)) {
                $fill += [
                    'salary_min' => $ai->salaryMin,
                    'salary_max' => $ai->salaryMax,
                    'currency' => $ai->currency,
                    'salary_period' => $ai->salaryPeriod,
                    'salary_text' => $ai->salaryText ? mb_substr($ai->salaryText, 0, 255) : $vacancy->salary_text,
                ];
            }
            if ($vacancy->work_mode === null && $ai->workMode !== null) {
                $fill['work_mode'] = $ai->workMode;
            }
            if (($vacancy->location === null || $vacancy->location === '') && $ai->location !== null) {
                $fill['location'] = mb_substr($ai->location, 0, 255);
            }
            if (empty($vacancy->country_restriction) && $ai->countryRestriction !== []) {
                $fill['country_restriction'] = $ai->countryRestriction;
            }
            if ($fill) {
                $vacancy->update($fill);
            }

            $vacancy->evaluations()->update(['is_current' => false]);
            VacancyEvaluation::create([
                'vacancy_id' => $vacancy->id,
                'provider' => $ai->provider,
                'model' => $ai->model,
                'description_hash' => $hash,
                'grade_role' => $ai->gradeRole,
                'evidence_role' => $ai->evidenceRole,
                'grade_level' => $ai->gradeLevel,
                'evidence_level' => $ai->evidenceLevel,
                'grade_growth' => $ai->gradeGrowth,
                'evidence_growth' => $ai->evidenceGrowth,
                'benefits' => array_values(array_unique(array_merge($vacancy->benefits ?? [], $ai->benefits))),
                'requirements_met' => $ai->requirementsMet,
                'requirements_missing' => $ai->requirementsMissing,
                'years_experience_required' => $ai->yearsExperienceRequired,
                'is_current' => true,
                // se completan en rescore()
                'points_a' => 0, 'points_e' => 0, 'points_f' => 0, 'total' => 0, 'max_possible' => 0,
            ]);

            return $this->rescore($vacancy->fresh());
        });
    }

    /**
     * Corrección manual de una nota (plan, sección 12: "puedo corregir una nota a mano y el puntaje se recalcula").
     *
     * @param  array{role: int, level: int, growth: int}  $grades
     */
    public function applyManual(Vacancy $vacancy, array $grades, ?string $note = null): VacancyEvaluation
    {
        return DB::transaction(function () use ($vacancy, $grades, $note) {
            $current = $vacancy->evaluation()->first();
            $evidence = fn (string $k, int $new) => ($current?->{"grade_{$k}"} === $new && $current?->{"evidence_{$k}"})
                ? $current->{"evidence_{$k}"}
                : 'Corregida a mano'.($note ? ": {$note}" : '.');

            $vacancy->evaluations()->update(['is_current' => false]);
            VacancyEvaluation::create([
                'vacancy_id' => $vacancy->id,
                'provider' => 'manual',
                'model' => $current?->provider !== 'code' ? $current?->provider : null,
                'description_hash' => $vacancy->description_hash,
                'grade_role' => $grades['role'],
                'evidence_role' => $evidence('role', $grades['role']),
                'grade_level' => $grades['level'],
                'evidence_level' => $evidence('level', $grades['level']),
                'grade_growth' => $grades['growth'],
                'evidence_growth' => $evidence('growth', $grades['growth']),
                'benefits' => $current?->benefits ?? $vacancy->benefits,
                'requirements_met' => $current?->requirements_met,
                'requirements_missing' => $current?->requirements_missing,
                'years_experience_required' => $current?->years_experience_required,
                'is_current' => true,
                'points_a' => 0, 'points_e' => 0, 'points_f' => 0, 'total' => 0, 'max_possible' => 0,
            ]);

            return $this->rescore($vacancy->fresh());
        });
    }

    private function evaluationAttributes(array $row): array
    {
        $s = $row['score'];

        return [
            'points_a' => $s['points']['A'],
            'points_b' => $s['points']['B'],
            'points_c' => $s['points']['C'],
            'points_d' => $s['points']['D'],
            'points_e' => $s['points']['E'],
            'points_f' => $s['points']['F'],
            'total' => $s['total'],
            'max_possible' => $s['max_possible'],
            'complete' => $s['complete'],
            'salary_assumed' => $s['salary_assumed'],
            'decision' => $s['decision'],
            'alerts' => $row['alerts'],
        ];
    }

    private function seniorTitleWord(string $title): ?string
    {
        $t = mb_strtolower($title);
        foreach (config('busquemos.preferences.relevance.exclude_title_words', []) as $w) {
            if (preg_match('/\b'.preg_quote(mb_strtolower($w), '/').'\b\.?/u', $t)) {
                return $w;
            }
        }

        return null;
    }
}
