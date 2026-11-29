<?php

namespace App\Services\Scoring;

final class ScoreInput
{
    /** @param  list<string>  $benefits */
    public function __construct(
        public readonly ?float $salaryCopMonth,
        public readonly ?string $workMode,                // remote | hybrid
        public readonly ?int $gradeRole = null,           // B: 0–4 (IA)
        public readonly ?int $gradeLevel = null,          // C: 0–4 (IA)
        public readonly ?int $gradeGrowth = null,         // D: 0–4 (IA)
        public readonly array $benefits = [],
    ) {}
}
