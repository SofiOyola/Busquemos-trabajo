<?php

namespace App\Services\Sources;

use App\Data\VacancyData;
use App\Services\Scoring\BenefitDetector;
use App\Services\Scoring\SalaryTextParser;
use Carbon\CarbonImmutable;

/**
 * Remotive: GET /remote-jobs, sin clave.
 * Reglas: máximo 4 consultas al día (hacemos 1), las vacantes llegan con 24 h de retraso,
 * enlazar a la URL de Remotive y nombrarlo como fuente, no reenviarlas a otros portales.
 */
class RemotiveSource extends HttpSource
{
    public function __construct(
        private readonly SalaryTextParser $salaryParser,
        private readonly BenefitDetector $benefits,
    ) {}

    public function key(): string
    {
        return 'remotive';
    }

    public function label(): string
    {
        return 'Remotive';
    }

    /** Remotive permite máximo 4 consultas al día: dejamos al menos 6 horas entre una y otra. */
    public function minHoursBetweenRuns(): int
    {
        return 6;
    }

    public function fetch(): iterable
    {
        $cfg = config('busquemos.sources.remotive');

        $json = $this->getJson($cfg['base_url'].'/remote-jobs', array_filter([
            'category' => $cfg['category'] ?? null,
            'limit' => $cfg['limit'] ?? null,
        ]));

        foreach ($json['jobs'] ?? [] as $item) {
            yield $this->map($item);
        }
    }

    public function map(array $item): VacancyData
    {
        $salary = $this->salaryParser->parse($item['salary'] ?? null);
        $location = trim($item['candidate_required_location'] ?? '') ?: null;

        return new VacancyData(
            source: $this->key(),
            sourceMethod: 'api',
            externalId: (string) $item['id'],
            title: trim($item['title']),
            company: trim($item['company_name'] ?? '') ?: null,
            url: $item['url'],
            location: $location,
            workMode: 'remote',
            countryRestriction: $location ? array_map('trim', explode(',', $location)) : [],
            salaryMin: $salary['min'] ?? null,
            salaryMax: $salary['max'] ?? null,
            currency: $salary['currency'] ?? null,
            salaryPeriod: $salary['period'] ?? null,
            salaryText: trim($item['salary'] ?? '') ?: null,
            jobType: $item['job_type'] ?? null,
            seniority: null,
            publishedAt: isset($item['publication_date']) ? CarbonImmutable::parse($item['publication_date'], 'UTC') : null,
            description: self::plain($item['description'] ?? null),
            benefits: $this->benefits->fromText($item['description'] ?? null),
            tags: $item['tags'] ?? [],
            salaryPeriodInferred: $salary['period_inferred'] ?? false,
        );
    }
}
