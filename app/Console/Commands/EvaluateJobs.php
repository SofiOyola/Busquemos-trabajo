<?php

namespace App\Console\Commands;

use App\Jobs\EvaluateVacancyWithAi;
use App\Models\Vacancy;
use App\Services\Ai\AiException;
use App\Services\Ai\AiProvider;
use App\Services\Ai\VacancyAiEvaluator;
use Illuminate\Console\Command;

class EvaluateJobs extends Command
{
    protected $signature = 'jobs:evaluate
        {--limit= : Máximo de vacantes (por defecto AI_MAX_PER_RUN)}
        {--vacancy=* : Solo estas vacantes (id)}
        {--sync : Evaluar aquí mismo en lugar de enviarlas a la cola}
        {--force : Reevaluar aunque el texto no haya cambiado}';

    protected $description = 'Califica con IA los criterios B, C y D de las vacantes que pasaron los filtros';

    public function handle(AiProvider $ai, VacancyAiEvaluator $evaluator): int
    {
        $limit = (int) ($this->option('limit') ?: config('busquemos.ai.max_per_run'));

        $query = $this->option('vacancy')
            ? Vacancy::whereIn('id', $this->option('vacancy'))
            : VacancyAiEvaluator::pendingQuery()->latest('first_seen_at');

        $vacancies = $query->limit($limit)->get();
        $this->line("IA: <info>{$ai->name()}</info> ({$ai->model()}) · {$vacancies->count()} vacantes");

        if (! $this->option('sync')) {
            $vacancies->each(fn ($v) => EvaluateVacancyWithAi::dispatch($v, (bool) $this->option('force')));
            $this->line('Enviadas a la cola. Las procesa `php artisan queue:work`.');

            return self::SUCCESS;
        }

        $counts = [];
        $failed = 0;
        foreach ($vacancies as $v) {
            try {
                $r = $evaluator->evaluate($v, (bool) $this->option('force'));
                $counts[$r] = ($counts[$r] ?? 0) + 1;
                if ($r === 'evaluated') {
                    $e = $v->fresh()->evaluation;
                    $this->line(sprintf('  %5.1f  %s', $e->total, mb_strimwidth($v->title, 0, 60, '…')));
                }
            } catch (AiException $e) {
                $failed++;
                $this->error("  #{$v->id}: {$e->getMessage()}");
            }
        }

        $this->line(collect($counts)->map(fn ($n, $k) => "{$k}: {$n}")->implode(' · ').($failed ? " · fallidas: {$failed}" : ''));

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
