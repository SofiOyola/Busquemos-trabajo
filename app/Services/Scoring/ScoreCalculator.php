<?php

namespace App\Services\Scoring;

use InvalidArgumentException;

/**
 * Paso 2 y 3 de la metodología: puntaje sobre 100 y decisión.
 * Los pesos vienen de config/scoring.yaml. Si falta una nota de la IA,
 * ese criterio queda pendiente y no hay decisión todavía.
 */
class ScoreCalculator
{
    public function __construct(private readonly array $config) {}

    public static function fromConfig(): self
    {
        return new self(config('busquemos.scoring'));
    }

    /**
     * @return array{
     *   points: array{A: float, B: ?float, C: ?float, D: ?float, E: float, F: float},
     *   total: float, complete: bool, pending: list<string>,
     *   decision: ?string, decision_label: ?string,
     *   salary_assumed: bool, max_possible: float
     * }
     */
    public function score(ScoreInput $in): array
    {
        $w = $this->config['weights'];

        $salaryAssumed = $in->salaryCopMonth === null;
        $salary = $in->salaryCopMonth ?? (float) $this->config['salary']['minimum_cop_month'];

        $points = [
            'A' => $this->salaryPoints($salary),
            'B' => $this->gradePoints($in->gradeRole, $w['B_role']),
            'C' => $this->gradePoints($in->gradeLevel, $w['C_level']),
            'D' => $this->gradePoints($in->gradeGrowth, $w['D_growth']),
            'E' => $this->benefitPoints($in->benefits),
            'F' => $this->workModePoints($in->workMode),
        ];

        $pending = array_keys(array_filter($points, fn ($p) => $p === null));
        $total = round(array_sum(array_filter($points, fn ($p) => $p !== null)), 2);
        $maxPossible = $total + array_sum(array_map(
            fn ($k) => ['B' => $w['B_role'], 'C' => $w['C_level'], 'D' => $w['D_growth']][$k],
            $pending,
        ));

        $decision = $pending === [] ? $this->decide($total) : null;

        return [
            'points' => $points,
            'total' => $total,
            'complete' => $pending === [],
            'pending' => $pending,
            'decision' => $decision['key'] ?? null,
            'decision_label' => $decision['label'] ?? null,
            'salary_assumed' => $salaryAssumed,
            'max_possible' => round($maxPossible, 2),
        ];
    }

    /** A = peso × (0,5 + 0,5 × avance), avance = (salario − mín) ÷ (ideal − mín), con tope 1. */
    public function salaryPoints(float $salaryCop): float
    {
        $min = (float) $this->config['salary']['minimum_cop_month'];
        $ideal = (float) $this->config['salary']['ideal_cop_month'];
        $progress = max(0.0, min(1.0, ($salaryCop - $min) / ($ideal - $min)));

        return round($this->config['weights']['A_salary'] * (0.5 + 0.5 * $progress), 2);
    }

    public function gradePoints(?int $grade, float $weight): ?float
    {
        if ($grade === null) {
            return null;
        }
        if ($grade < 0 || $grade > 4) {
            throw new InvalidArgumentException("La nota debe estar entre 0 y 4, llegó {$grade}.");
        }

        return round($weight * $grade / 4, 2);
    }

    /** @param  list<string>  $benefits */
    public function benefitPoints(array $benefits): float
    {
        $table = $this->config['benefits_points'];
        $sum = array_sum(array_map(fn ($b) => $table[$b] ?? 0, array_unique($benefits)));

        return (float) min($sum, $this->config['weights']['E_benefits']);
    }

    public function workModePoints(?string $workMode): float
    {
        $t = $this->config['work_mode_points'];

        return (float) match ($workMode) {
            'remote' => $t['remote'],
            'hybrid' => $t['hybrid_bucaramanga'], // las híbridas fuera de Bucaramanga ya salieron en F2
            default => 0,
        };
    }

    /** @return array{key: string, label: string, min: int} */
    public function decide(float $total): array
    {
        foreach ($this->config['decisions'] as $d) {
            if ($total >= $d['min']) {
                return $d;
            }
        }

        return end($this->config['decisions']);
    }

    /**
     * Orden: mayor puntaje primero; si la diferencia es menor al margen, gana la mejor nota en D.
     *
     * @param  array{total: float, grade_growth: ?int}  $a
     * @param  array{total: float, grade_growth: ?int}  $b
     */
    public function compare(array $a, array $b): int
    {
        $margin = $this->config['tie_break_margin'];
        if (abs($a['total'] - $b['total']) < $margin && ($a['grade_growth'] ?? 0) !== ($b['grade_growth'] ?? 0)) {
            return ($b['grade_growth'] ?? 0) <=> ($a['grade_growth'] ?? 0);
        }

        return $b['total'] <=> $a['total'];
    }
}
