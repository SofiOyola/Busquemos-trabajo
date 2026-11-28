<?php

namespace App\Services\Scoring;

use App\Data\VacancyData;
use Carbon\CarbonImmutable;

/**
 * Alertas (plan, sección 4.4). No cambian el puntaje: avisan qué revisar.
 */
class AlertDetector
{
    public const ASK_SALARY = 'preguntar_salario';

    public const REVIEW_SALARY = 'revisar_salario';

    public const PARTIAL = 'evaluacion_parcial';

    public const COUNTRY_RESTRICTED = 'remoto_con_restriccion_de_pais';

    public const MUCH_EXPERIENCE = 'pide_mucha_experiencia';

    public const OLD_POST = 'publicacion_antigua';

    public const UNKNOWN_WORK_MODE = 'revisar_modalidad';

    public const LABELS = [
        self::ASK_SALARY => 'Preguntar salario',
        self::REVIEW_SALARY => 'Revisar salario',
        self::PARTIAL => 'Evaluación parcial',
        self::COUNTRY_RESTRICTED => 'Remoto con restricción de país',
        self::MUCH_EXPERIENCE => 'Pide mucha experiencia',
        self::OLD_POST => 'Publicación antigua',
        self::UNKNOWN_WORK_MODE => 'Revisar modalidad',
    ];

    public function __construct(
        private readonly string $homeCountry = 'Colombia',
        private readonly int $maxAgeDays = 21,
        private readonly int $maxYears = 2,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('busquemos.preferences.employment.home_country', 'Colombia'),
            (int) config('busquemos.scoring.alerts.max_age_days', 21),
            (int) config('busquemos.scoring.alerts.max_years_experience_for_junior', 2),
        );
    }

    /** @return list<string> */
    public function detect(VacancyData $v, ?float $salaryCopMonth, bool $salaryPeriodInferred = false, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $alerts = [];

        if ($v->salaryMin === null && $v->salaryMax === null && ($v->salaryText === null || trim($v->salaryText) === '')) {
            $alerts[] = self::ASK_SALARY;
        } elseif ($salaryCopMonth === null || $salaryPeriodInferred) {
            $alerts[] = self::REVIEW_SALARY;
        }

        if ($v->partial || $v->description === null || mb_strlen(strip_tags($v->description)) < 300) {
            $alerts[] = self::PARTIAL;
        }

        if ($v->workMode === 'remote' && $this->restrictedOutsideHome($v->countryRestriction)) {
            $alerts[] = self::COUNTRY_RESTRICTED;
        }

        if ($v->workMode === null) {
            $alerts[] = self::UNKNOWN_WORK_MODE;
        }

        if ($this->yearsRequested($v->description) > $this->maxYears) {
            $alerts[] = self::MUCH_EXPERIENCE;
        }

        if ($v->publishedAt !== null && $v->publishedAt->diffInDays($now) > $this->maxAgeDays) {
            $alerts[] = self::OLD_POST;
        }

        return $alerts;
    }

    /** @param  list<string>  $countries */
    public function restrictedOutsideHome(array $countries): bool
    {
        $countries = array_filter($countries, fn ($c) => ! in_array(mb_strtolower($c), ['remoto', 'remote', 'worldwide', 'anywhere', 'global'], true));
        if ($countries === []) {
            return false;
        }
        $home = mb_strtolower($this->homeCountry);
        foreach ($countries as $c) {
            $c = mb_strtolower($c);
            if (str_contains($c, $home) || str_contains($c, 'latam') || str_contains($c, 'latin america') || str_contains($c, 'americas') || str_contains($c, 'south america')) {
                return false;
            }
        }

        return true;
    }

    /** Mayor número de años de experiencia que menciona el texto ("3+ years", "2 años o más"). */
    public function yearsRequested(?string $text): int
    {
        if ($text === null) {
            return 0;
        }
        $plain = mb_strtolower(html_entity_decode(strip_tags($text)));
        // "3+ years", "2 años o más", "1-2 years" (en un rango cuenta el mínimo: "1-2" pide 1).
        preg_match_all('/(\d{1,2})\s*\+?\s*(?:(?:-|–|a|to)\s*\d{1,2}\s*)?(?:years?|yrs?|años?)\b/u', $plain, $m);

        return $m[1] === [] ? 0 : max(array_map('intval', $m[1]));
    }
}
