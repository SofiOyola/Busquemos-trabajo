<?php

namespace App\Services\Scoring;

/**
 * Pasa cualquier salario a COP mensual antes de compararlo (plan, sección 3.2).
 * Si no se conoce la moneda o el periodo, devuelve null: no se adivina.
 */
class CurrencyConverter
{
    /** @param  array<string, float>  $ratesToCop  p. ej. ['USD' => 4000] */
    public function __construct(
        private readonly array $ratesToCop,
        private readonly array $hoursPerMonth = ['full_time' => 160, 'part_time' => 80],
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            ['COP' => 1.0, 'USD' => (float) config('busquemos.usd_cop_rate')],
            config('busquemos.scoring.salary.hours_per_month'),
        );
    }

    public function toCopMonthly(?float $amount, ?string $currency, ?string $period, ?string $jobType = null): ?float
    {
        if ($amount === null || $amount <= 0 || $currency === null || $period === null) {
            return null;
        }

        $rate = $this->ratesToCop[strtoupper($currency)] ?? null;
        if ($rate === null) {
            return null;
        }

        $monthly = match ($period) {
            'month' => $amount,
            'year' => $amount / 12,
            'hour' => $amount * ($this->hoursPerMonth[$jobType === 'part_time' ? 'part_time' : 'full_time']),
            default => null,
        };

        return $monthly === null ? null : round($monthly * $rate, 2);
    }

    /**
     * Valor representativo de un rango: el mínimo, porque es lo que se puede asegurar.
     */
    public function rangeToCopMonthly(?float $min, ?float $max, ?string $currency, ?string $period, ?string $jobType = null): ?float
    {
        return $this->toCopMonthly($min ?? $max, $currency, $period, $jobType);
    }
}
