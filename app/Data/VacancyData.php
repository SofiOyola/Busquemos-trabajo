<?php

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * Formato común de una vacante (plan, sección 6.1).
 * Lo que la fuente no trae queda en null: nunca se inventa.
 */
final class VacancyData
{
    /**
     * @param  list<string>  $benefits  claves de config/scoring.yaml (salud, vacaciones, ...)
     * @param  list<string>  $countryRestriction  países a los que se limita un "remoto"
     * @param  list<string>  $tags
     */
    public function __construct(
        public readonly string $source,
        public readonly string $sourceMethod,
        public readonly string $externalId,
        public readonly string $title,
        public readonly ?string $company,
        public readonly string $url,
        public readonly ?string $location = null,
        public readonly ?string $workMode = null,          // remote | hybrid | onsite | null
        public readonly array $countryRestriction = [],
        public readonly ?float $salaryMin = null,
        public readonly ?float $salaryMax = null,
        public readonly ?string $currency = null,
        public readonly ?string $salaryPeriod = null,      // month | year | hour | null
        public readonly ?string $salaryText = null,
        public readonly ?string $jobType = null,           // full_time | part_time | contract | internship | freelance
        public readonly ?string $seniority = null,
        public readonly ?CarbonImmutable $publishedAt = null,
        public readonly ?string $description = null,
        public readonly array $benefits = [],
        public readonly array $tags = [],
        public readonly bool $partial = false,
        public readonly bool $salaryPeriodInferred = false,
    ) {}

    public function toArray(): array
    {
        return get_object_vars($this);
    }
}
