<?php

namespace App\Services\Import;

use App\Data\VacancyData;
use App\Models\AgentRun;
use App\Models\Source;
use App\Models\Vacancy;
use App\Models\VacancyEvaluation;
use App\Services\Scoring\AlertDetector;
use App\Services\Scoring\CurrencyConverter;
use App\Services\Scoring\Filters;
use App\Services\Scoring\ScoreCalculator;
use App\Services\Scoring\ScoreInput;
use App\Services\Sources\JobSource;
use App\Services\Support\UrlNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Trae vacantes de una fuente, las normaliza, aplica filtros F1/F2 y calcula
 * los criterios que hace el código (A, E y F). B, C y D quedan pendientes para la IA (semana 2).
 */
class VacancyImporter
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

    public function import(JobSource $source, bool $dryRun = false, ?callable $onItem = null): ImportResult
    {
        $result = new ImportResult;
        $sourceModel = $this->sourceModel($source);
        $now = CarbonImmutable::now();

        $run = $dryRun ? null : AgentRun::create(['source_id' => $sourceModel->id, 'started_at' => $now, 'status' => 'running']);
        $seenIds = [];

        try {
            foreach ($source->fetch() as $data) {
                $result->fetched++;
                $seenIds[] = $data->externalId;
                $row = $this->evaluate($data, $now);

                if (! $row['passed']) {
                    $result->discarded++;
                    foreach (array_keys($row['reasons']) as $code) {
                        $result->discardReasons[$code] = ($result->discardReasons[$code] ?? 0) + 1;
                    }
                }

                if ($onItem) {
                    $onItem($data, $row);
                }

                if (! $dryRun) {
                    $this->persist($sourceModel, $data, $row, $now) ? $result->created++ : $result->updated++;
                }
            }

            // Get on Board pide quitar las vacantes que ya no están publicadas.
            if (! $dryRun && $result->fetched > 0) {
                $result->removed = Vacancy::where('source_id', $sourceModel->id)
                    ->whereNull('removed_at')
                    ->whereNotIn('external_id', $seenIds)
                    ->update(['removed_at' => $now]);
            }
        } catch (Throwable $e) {
            $result->error = $e->getMessage();
        }

        if (! $dryRun) {
            $run->update([
                'status' => $result->ok() ? 'ok' : 'failed',
                'finished_at' => CarbonImmutable::now(),
                'fetched' => $result->fetched,
                'created' => $result->created,
                'updated' => $result->updated,
                'discarded' => $result->discarded,
                'removed' => $result->removed,
                'error' => $result->error,
            ]);
            $sourceModel->update([
                'last_run_at' => $now,
                'last_success_at' => $result->ok() ? $now : $sourceModel->last_success_at,
                'last_error' => $result->error,
            ]);
        }

        return $result;
    }

    /**
     * Cálculo puro (sin base de datos): COP mensual, filtros, alertas y puntaje parcial.
     */
    public function evaluate(VacancyData $v, ?CarbonImmutable $now = null): array
    {
        $cop = $this->currency->rangeToCopMonthly($v->salaryMin, $v->salaryMax, $v->currency, $v->salaryPeriod, $v->jobType);

        $filter = $this->filters->apply($cop, $v->workMode, $v->location);
        $reasons = $filter->reasons;

        if ($word = $this->seniorTitleWord($v->title)) {
            $reasons['P1'] = "P1: el cargo dice \"{$word}\" (filtro de relevancia).";
        }

        $alerts = $this->alerts->detect($v, $cop, $v->salaryPeriodInferred, $now);

        $score = $this->calculator->score(new ScoreInput(
            salaryCopMonth: $cop,
            workMode: $v->workMode,
            benefits: $v->benefits,
        ));

        return [
            'salary_cop_month' => $cop,
            'passed' => $reasons === [],
            'reasons' => $reasons,
            'alerts' => $alerts,
            'score' => $score,
        ];
    }

    private function seniorTitleWord(string $title): ?string
    {
        $words = config('busquemos.preferences.relevance.exclude_title_words', []);
        $t = mb_strtolower($title);
        foreach ($words as $w) {
            if (preg_match('/\b'.preg_quote(mb_strtolower($w), '/').'\b\.?/u', $t)) {
                return $w;
            }
        }

        return null;
    }

    /** @return bool true si la vacante es nueva */
    private function persist(Source $source, VacancyData $v, array $row, CarbonImmutable $now): bool
    {
        return DB::transaction(function () use ($source, $v, $row, $now) {
            $hash = $v->description ? hash('sha256', $v->description) : null;

            $vacancy = Vacancy::firstOrNew(['source_id' => $source->id, 'external_id' => $v->externalId]);
            $isNew = ! $vacancy->exists;

            $vacancy->fill([
                'source_method' => $v->sourceMethod,
                'title' => mb_substr($v->title, 0, 255),
                'company' => $v->company ? mb_substr($v->company, 0, 255) : null,
                'location' => $v->location ? mb_substr($v->location, 0, 255) : null,
                'work_mode' => $v->workMode,
                'country_restriction' => $v->countryRestriction,
                'salary_min' => $v->salaryMin,
                'salary_max' => $v->salaryMax,
                'currency' => $v->currency,
                'salary_period' => $v->salaryPeriod,
                'salary_text' => $v->salaryText ? mb_substr($v->salaryText, 0, 255) : null,
                'salary_cop_month' => $row['salary_cop_month'],
                'job_type' => $v->jobType,
                'seniority' => $v->seniority,
                'published_at' => $v->publishedAt,
                'description' => $v->description,
                'description_hash' => $hash,
                'url' => $v->url,
                'normalized_url' => mb_substr(UrlNormalizer::normalize($v->url), 0, 512),
                'dedup_key' => mb_substr(UrlNormalizer::dedupKey($v->company, $v->title, $v->workMode), 0, 255),
                'benefits' => $v->benefits,
                'tags' => $v->tags,
                'partial' => $v->partial,
                'passed_filters' => $row['passed'],
                'discard_reason' => $row['passed'] ? null : implode(' ', $row['reasons']),
                'alerts' => $row['alerts'],
                'last_seen_at' => $now,
                'removed_at' => null,
            ]);
            if ($isNew) {
                $vacancy->first_seen_at = $now;
            }
            $vacancy->save();

            $vacancy->links()->updateOrCreate(
                ['source_id' => $source->id],
                ['external_id' => $v->externalId, 'url' => $v->url],
            );

            $this->saveCodeEvaluation($vacancy, $row, $hash);

            return $isNew;
        });
    }

    /**
     * Guarda la evaluación del código (A, E, F). Si ya hay una evaluación de IA o manual
     * para la vacante, solo se actualizan A, E y F y se recalcula el total con sus notas.
     */
    private function saveCodeEvaluation(Vacancy $vacancy, array $row, ?string $hash): void
    {
        $current = $vacancy->evaluation()->first();

        $score = $current && $current->provider !== 'code'
            ? $this->calculator->score(new ScoreInput(
                salaryCopMonth: $row['salary_cop_month'],
                workMode: $vacancy->work_mode,
                gradeRole: $current->grade_role,
                gradeLevel: $current->grade_level,
                gradeGrowth: $current->grade_growth,
                benefits: $current->benefits ?? $vacancy->benefits ?? [],
            ))
            : $row['score'];

        $attrs = [
            'points_a' => $score['points']['A'],
            'points_b' => $score['points']['B'],
            'points_c' => $score['points']['C'],
            'points_d' => $score['points']['D'],
            'points_e' => $score['points']['E'],
            'points_f' => $score['points']['F'],
            'total' => $score['total'],
            'max_possible' => $score['max_possible'],
            'complete' => $score['complete'],
            'salary_assumed' => $score['salary_assumed'],
            'decision' => $score['decision'],
            'alerts' => $row['alerts'],
        ];

        if ($current) {
            $current->update($attrs);

            return;
        }

        VacancyEvaluation::create($attrs + [
            'vacancy_id' => $vacancy->id,
            'provider' => 'code',
            'description_hash' => $hash,
            'benefits' => $vacancy->benefits,
            'is_current' => true,
        ]);
    }

    private function sourceModel(JobSource $source): Source
    {
        return Source::firstOrCreate(
            ['key' => $source->key()],
            ['name' => $source->label(), 'method' => $source->method(), 'group' => SourceRegistry::GROUPS[$source->key()] ?? null],
        );
    }
}
