<?php

namespace App\Console\Commands;

use App\Data\VacancyData;
use App\Services\Import\SourceRegistry;
use App\Services\Import\VacancyImporter;
use App\Services\Scoring\AlertDetector;
use Illuminate\Console\Command;

class ImportJobs extends Command
{
    protected $signature = 'jobs:import
        {--source=* : Solo estas fuentes (getonbrd, remotive, himalayas)}
        {--dry-run : Consulta y calcula, pero no guarda nada}
        {--force : Consultar aunque no haya pasado el tiempo mínimo entre consultas}
        {--show=10 : Cuántas vacantes mostrar al final, ordenadas por puntaje}';

    protected $description = 'Trae vacantes de las APIs públicas, aplica los filtros F1/F2 y calcula los criterios A, E y F';

    public function handle(SourceRegistry $registry, VacancyImporter $importer): int
    {
        $keys = $this->option('source') ?: $registry->keys();
        $dry = (bool) $this->option('dry-run');
        $rows = [];
        $failed = false;

        if ($dry) {
            $this->warn('Modo de prueba: no se guarda nada.');
        }

        foreach ($keys as $key) {
            $source = $registry->make($key);
            $this->line("→ <info>{$source->label()}</info>");

            $result = $importer->import($source, $dry, function (VacancyData $v, array $row) use (&$rows, $source) {
                if ($row['passed']) {
                    $rows[] = [$row['score']['total'], $row['score']['max_possible'], $source->label(), $v, $row];
                }
            }, (bool) $this->option('force'));

            if ($result->skipped) {
                $this->line("  Omitida: {$result->skipped}");

                continue;
            }

            $this->line(sprintf(
                '  %d traídas · %d nuevas · %d actualizadas · %d descartadas%s',
                $result->fetched, $result->created, $result->updated, $result->discarded,
                $result->discardReasons ? ' ('.collect($result->discardReasons)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', ').')' : '',
            ));

            if (! $result->ok()) {
                $failed = true;
                $this->error("  Error: {$result->error}");
            }
        }

        $this->showTop($rows, (int) $this->option('show'));

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function showTop(array $rows, int $n): void
    {
        if ($n <= 0 || $rows === []) {
            return;
        }
        usort($rows, fn ($a, $b) => $b[0] <=> $a[0]);

        $this->newLine();
        $this->line('Mejores vacantes que pasaron los filtros (puntaje parcial: A + E + F; B, C y D llegan con la IA):');
        $this->table(
            ['Pts', 'Máx', 'Fuente', 'Cargo', 'Empresa', 'COP/mes', 'Alertas'],
            array_map(fn ($r) => [
                number_format($r[0], 2, ',', '.'),
                number_format($r[1], 0),
                $r[2],
                mb_strimwidth($r[3]->title, 0, 40, '…'),
                mb_strimwidth($r[3]->company ?? '—', 0, 20, '…'),
                $r[4]['salary_cop_month'] ? number_format($r[4]['salary_cop_month'], 0, ',', '.') : 'no informado',
                implode(', ', array_map(fn ($a) => AlertDetector::LABELS[$a] ?? $a, $r[4]['alerts'])),
            ], array_slice($rows, 0, $n)),
        );
    }
}
