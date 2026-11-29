<?php

namespace App\Jobs;

use App\Models\Vacancy;
use App\Services\Ai\AiException;
use App\Services\Ai\VacancyAiEvaluator;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Evaluación con IA en cola (plan, sección 5.1). */
class EvaluateVacancyWithAi implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public array $backoff = [30, 120, 600];

    public function __construct(public Vacancy $vacancy, public bool $force = false) {}

    public function handle(VacancyAiEvaluator $evaluator): void
    {
        try {
            $evaluator->evaluate($this->vacancy, $this->force);
        } catch (AiException $e) {
            // Queda registrado en la evaluación vigente; se reintenta según $backoff.
            $this->vacancy->evaluation()->update(['error' => $e->getMessage()]);
            throw $e;
        }
    }
}
