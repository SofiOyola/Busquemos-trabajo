<?php

namespace App\Services\Ai;

use App\Models\Vacancy;
use App\Services\Scoring\VacancyScorer;

/**
 * Evalúa una vacante con la IA, sin gastar de más:
 * solo vacantes que pasaron F1/F2 y nunca dos veces el mismo texto con el mismo proveedor.
 */
class VacancyAiEvaluator
{
    public function __construct(
        private readonly AiProvider $ai,
        private readonly VacancyScorer $scorer,
    ) {}

    /** @return 'evaluated'|'skipped_same_text'|'skipped_filtered'|'skipped_manual' */
    public function evaluate(Vacancy $vacancy, bool $force = false): string
    {
        if (! $vacancy->passed_filters && ! $force) {
            return 'skipped_filtered';
        }

        $current = $vacancy->evaluation()->first();
        if ($current?->provider === 'manual' && ! $force) {
            return 'skipped_manual'; // una corrección a mano no se pisa
        }

        $text = $vacancy->textForAi();
        $hash = hash('sha256', $this->ai->name().'|'.$this->ai->model().'|'.$text);

        $already = $vacancy->evaluations()
            ->where('provider', $this->ai->name())
            ->where('description_hash', $hash)
            ->exists();
        if ($already && ! $force) {
            return 'skipped_same_text';
        }

        $this->scorer->applyAi($vacancy, $this->ai->evaluate($text), $hash);

        return 'evaluated';
    }

    /** Vacantes activas que aún no tienen notas de IA ni corrección manual. */
    public static function pendingQuery()
    {
        return Vacancy::active()->whereHas('evaluation', fn ($q) => $q->where('provider', 'code'));
    }
}
