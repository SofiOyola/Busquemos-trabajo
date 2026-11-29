<?php

namespace App\Services\Sources;

use App\Data\VacancyData;
use App\Services\Scoring\BenefitDetector;
use Carbon\CarbonImmutable;

/**
 * Himalayas: /jobs/api/search, sin clave.
 * Reglas: los datos se refrescan cada 24 h (una pasada diaria), enlace visible a himalayas.app,
 * mencionar la fuente y postular por applicationLink.
 */
class HimalayasSource extends HttpSource
{
    private const PERIOD = ['annual' => 'year', 'yearly' => 'year', 'monthly' => 'month', 'hourly' => 'hour'];

    private const JOB_TYPE = ['full time' => 'full_time', 'part time' => 'part_time', 'contractor' => 'contract', 'intern' => 'internship', 'internship' => 'internship'];

    public function __construct(private readonly BenefitDetector $benefits) {}

    public function key(): string
    {
        return 'himalayas';
    }

    public function label(): string
    {
        return 'Himalayas';
    }

    public function fetch(): iterable
    {
        $cfg = config('busquemos.sources.himalayas');
        $seen = [];

        foreach ($cfg['queries'] as $q) {
            for ($page = 1; $page <= $cfg['max_pages']; $page++) {
                $json = $this->getJson($cfg['base_url'].'/search', array_filter([
                    'q' => $q,
                    'seniority' => $cfg['seniority'] ?? null,
                    'page' => $page,
                ]));

                $jobs = $json['jobs'] ?? [];
                foreach ($jobs as $item) {
                    $id = $item['guid'] ?? $item['applicationLink'];
                    if (isset($seen[$id])) {
                        continue;
                    }
                    $seen[$id] = true;
                    yield $this->map($item);
                }

                $this->pause($cfg['pause_ms']);
                $limit = $json['limit'] ?? 20;
                if (count($jobs) < $limit || ($json['offset'] ?? 0) + $limit >= ($json['totalCount'] ?? 0)) {
                    break;
                }
            }
        }
    }

    public function map(array $item): VacancyData
    {
        $hasSalary = ($item['minSalary'] ?? null) !== null || ($item['maxSalary'] ?? null) !== null;
        $currency = $item['currency'] ?? null;
        $period = self::PERIOD[strtolower($item['salaryPeriod'] ?? '')] ?? null;
        $restriction = $item['locationRestrictions'] ?? [];

        return new VacancyData(
            source: $this->key(),
            sourceMethod: 'api',
            externalId: $item['guid'] ?? $item['applicationLink'],
            title: trim($item['title']),
            company: $item['companyName'] ?? null,
            url: $item['applicationLink'] ?? $item['guid'],
            location: $restriction ? 'Remoto: '.implode(', ', $restriction) : 'Remoto (cualquier país)',
            workMode: 'remote',
            countryRestriction: $restriction,
            salaryMin: $hasSalary && isset($item['minSalary']) ? (float) $item['minSalary'] : null,
            salaryMax: $hasSalary && isset($item['maxSalary']) ? (float) $item['maxSalary'] : null,
            currency: $hasSalary ? $currency : null,
            salaryPeriod: $hasSalary ? $period : null,
            salaryText: $hasSalary ? trim(sprintf('%s %s–%s / %s', $currency ?? '?', $item['minSalary'] ?? '?', $item['maxSalary'] ?? '?', $item['salaryPeriod'] ?? '?')) : null,
            jobType: self::JOB_TYPE[strtolower($item['employmentType'] ?? '')] ?? null,
            seniority: isset($item['seniority'][0]) ? strtolower($item['seniority'][0]) : null,
            publishedAt: isset($item['pubDate']) ? CarbonImmutable::createFromTimestamp($item['pubDate']) : null,
            description: self::plain($item['description'] ?? null),
            benefits: $this->benefits->fromText($item['description'] ?? null),
            tags: $item['categories'] ?? [],
        );
    }
}
