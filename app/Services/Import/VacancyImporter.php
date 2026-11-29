<?php

namespace App\Services\Import;

use App\Data\VacancyData;
use App\Models\AgentRun;
use App\Models\Source;
use App\Models\Vacancy;
use App\Services\Dedup\Deduplicator;
use App\Services\Scoring\VacancyScorer;
use App\Services\Sources\JobSource;
use App\Services\Support\UrlNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Trae vacantes de una fuente, las normaliza, las agrupa si ya llegaron por otra fuente
 * y calcula filtros y puntaje con VacancyScorer. B, C y D los pone la IA (jobs:evaluate).
 */
class VacancyImporter
{
    /** @var array<string, Source> */
    private array $sourceCache = [];

    public function __construct(
        private readonly VacancyScorer $scorer,
        private readonly Deduplicator $dedup,
    ) {}

    public static function fromConfig(): self
    {
        return new self(VacancyScorer::fromConfig(), new Deduplicator);
    }

    public function import(JobSource $source, bool $dryRun = false, ?callable $onItem = null, bool $force = false): ImportResult
    {
        $result = new ImportResult;
        $sourceModel = $this->sourceModel($source);
        $now = CarbonImmutable::now();

        $minHours = method_exists($source, 'minHoursBetweenRuns') ? $source->minHoursBetweenRuns() : 0;
        if (! $force && $minHours > 0 && $sourceModel->last_success_at?->gt($now->subHours($minHours))) {
            $result->skipped = "Se consultó hace menos de {$minHours} h (límite de la API).";

            return $result;
        }

        $run = $dryRun ? null : AgentRun::create(['source_id' => $sourceModel->id, 'started_at' => $now, 'status' => 'running']);
        $seenIds = [];

        try {
            foreach ($source->fetch() as $data) {
                $result->fetched++;
                $seenIds[] = $data->externalId;
                $row = $this->scorer->compute($data, now: $now);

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
                    $this->persist($this->sourceFor($data, $source, $sourceModel), $data, $row, $now) ? $result->created++ : $result->updated++;
                }
            }

            // Get on Board pide quitar las vacantes que ya no están publicadas.
            if (! $dryRun && $result->fetched > 0 && $source->tracksRemovals()) {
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

    /** Cálculo puro (sin base de datos), para --dry-run. */
    public function evaluate(VacancyData $v, ?CarbonImmutable $now = null): array
    {
        return $this->scorer->compute($v, now: $now);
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
                'salary_period_inferred' => $v->salaryPeriodInferred,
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

            // Si llegó por otra fuente, se agrupa con la original (no se muestra dos veces).
            $this->dedup->link($vacancy);

            // Puntaje con las notas vigentes (código, IA o manual).
            $this->scorer->rescore($vacancy);

            return $isNew;
        });
    }

    private function sourceModel(JobSource $source): Source
    {
        return Source::firstOrCreate(
            ['key' => $source->key()],
            ['name' => $source->label(), 'method' => $source->method(), 'group' => SourceRegistry::GROUPS[$source->key()] ?? null],
        );
    }

    /** Una misma ejecución (p. ej. el correo) puede traer vacantes de varias plataformas. */
    private function sourceFor(VacancyData $data, JobSource $source, Source $default): Source
    {
        if ($data->source === $source->key()) {
            return $default;
        }

        return $this->sourceCache[$data->source] ??= Source::firstOrCreate(
            ['key' => $data->source],
            [
                'name' => SourceRegistry::LABELS[$data->source] ?? $data->source,
                'method' => $data->sourceMethod,
                'group' => SourceRegistry::GROUPS[$data->source] ?? $data->source,
            ],
        );
    }
}
