<?php

namespace App\Services\Sources;

use App\Data\VacancyData;
use App\Services\Scoring\BenefitDetector;
use Carbon\CarbonImmutable;

/**
 * Get on Board: API pública y sin clave.
 * Reglas: ≤ 20 consultas cada 5 s, actualizar cada 24 h, mostrar "Get on Board" y enlazar a public_url.
 * Salarios: la API los da en USD mensuales.
 */
class GetOnBoardSource extends HttpSource
{
    private const SENIORITY = ['1' => 'sin_experiencia', '2' => 'junior', '3' => 'semi_senior', '4' => 'senior', '5' => 'expert'];

    private const JOB_TYPE = ['1' => 'full_time', '2' => 'part_time', '3' => 'freelance', '4' => 'internship'];

    public function __construct(private readonly BenefitDetector $benefits) {}

    public function key(): string
    {
        return 'getonbrd';
    }

    public function label(): string
    {
        return 'Get on Board';
    }

    public function fetch(): iterable
    {
        $cfg = config('busquemos.sources.getonbrd');
        $seen = [];

        foreach ($cfg['queries'] as $query) {
            for ($page = 1; $page <= $cfg['max_pages']; $page++) {
                $json = $this->getJson($cfg['base_url'].'/search/jobs', [
                    'query' => $query,
                    'per_page' => $cfg['per_page'],
                    'page' => $page,
                    'expand' => '["company"]',
                ]);

                foreach ($json['data'] ?? [] as $item) {
                    if (isset($seen[$item['id']])) {
                        continue;
                    }
                    $seen[$item['id']] = true;
                    yield $this->map($item);
                }

                $this->pause($cfg['pause_ms']);
                if ($page >= ($json['meta']['total_pages'] ?? 1)) {
                    break;
                }
            }
        }
    }

    public function map(array $item): VacancyData
    {
        $a = $item['attributes'];

        [$workMode, $restriction] = match ($a['remote_modality'] ?? null) {
            'fully_remote' => ['remote', []],
            'remote_local' => ['remote', array_values(array_diff($a['countries'] ?? [], ['Remoto', 'Remote']))],
            'hybrid' => ['hybrid', []],
            'no_remote' => ['onsite', []],
            default => [($a['remote'] ?? false) ? 'remote' : null, []],
        };

        $description = trim(implode("\n\n", array_filter([
            self::plain($a['functions'] ?? null),
            self::plain($a['description'] ?? null),
            self::plain($a['desirable'] ?? null),
            self::plain($a['benefits'] ?? null),
        ])));

        $benefits = array_values(array_unique(array_merge(
            $this->benefits->fromPerks($a['perks'] ?? []),
            $this->benefits->fromText(($a['benefits'] ?? '').' '.($a['description'] ?? '')),
        )));

        $hasSalary = ($a['min_salary'] ?? null) !== null || ($a['max_salary'] ?? null) !== null;

        return new VacancyData(
            source: $this->key(),
            sourceMethod: 'api',
            externalId: (string) $item['id'],
            title: trim($a['title']),
            company: $a['company']['data']['attributes']['name'] ?? null,
            url: $item['links']['public_url'] ?? "https://www.getonbrd.com/jobs/{$item['id']}",
            location: implode(', ', $a['countries'] ?? []) ?: null,
            workMode: $workMode,
            countryRestriction: $restriction,
            salaryMin: isset($a['min_salary']) ? (float) $a['min_salary'] : null,
            salaryMax: isset($a['max_salary']) ? (float) $a['max_salary'] : null,
            currency: $hasSalary ? 'USD' : null,
            salaryPeriod: $hasSalary ? 'month' : null,
            salaryText: $hasSalary ? trim(sprintf('USD %s–%s/mes', $a['min_salary'] ?? '?', $a['max_salary'] ?? '?')) : null,
            jobType: self::JOB_TYPE[(string) ($a['modality']['data']['id'] ?? '')] ?? null,
            seniority: self::SENIORITY[(string) ($a['seniority']['data']['id'] ?? '')] ?? null,
            publishedAt: isset($a['published_at']) ? CarbonImmutable::createFromTimestamp($a['published_at']) : null,
            description: $description !== '' ? $description : null,
            benefits: $benefits,
            tags: [],
        );
    }
}
