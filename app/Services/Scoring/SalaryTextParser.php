<?php

namespace App\Services\Scoring;

/**
 * Lee salarios escritos como texto libre ("$57K - $67K", "$14/hour", "$3.5k–$5k/month").
 * Devuelve null en lo que no pueda leer con seguridad.
 */
class SalaryTextParser
{
    /**
     * @return array{min: ?float, max: ?float, currency: ?string, period: ?string, period_inferred: bool}|null
     */
    public function parse(?string $text): ?array
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $t = mb_strtolower(trim($text));

        $currency = match (true) {
            str_contains($t, 'cop') => 'COP',
            str_contains($t, 'eur') || str_contains($t, '€') => 'EUR',
            str_contains($t, 'usd') || str_contains($t, '$') => 'USD',
            default => null,
        };

        // Números con sufijo k opcional. Admite "35,3k", "3.5k", "57,000".
        preg_match_all('/(\d+(?:[.,]\d+)*)\s*(k)?/u', $t, $m, PREG_SET_ORDER);
        $amounts = [];
        foreach ($m as $match) {
            $amounts[] = $this->toNumber($match[1], ($match[2] ?? '') === 'k');
        }
        $amounts = array_values(array_filter($amounts, fn ($a) => $a > 0));

        if ($amounts === []) {
            return null;
        }

        $period = match (true) {
            (bool) preg_match('/\/\s*(h|hr|hour)|per hour|hourly|por hora|\/hora/u', $t) => 'hour',
            (bool) preg_match('/\/\s*(mo|month)|per month|monthly|mensual|\/mes|al mes/u', $t) => 'month',
            (bool) preg_match('/\/\s*(yr|year)|per year|annual|yearly|anual|al año|\bpa\b/u', $t) => 'year',
            default => null,
        };

        // "$57K" sin periodo: en portales remotos casi siempre es anual, pero se marca como inferido.
        $inferred = false;
        if ($period === null && max($amounts) >= 15000 && $currency !== 'COP') {
            $period = 'year';
            $inferred = true;
        }

        return [
            'min' => $amounts[0],
            'max' => $amounts[1] ?? null,
            'currency' => $currency,
            'period' => $period,
            'period_inferred' => $inferred,
        ];
    }

    private function toNumber(string $raw, bool $thousands): float
    {
        if ($thousands) {
            // En "3.5k" o "35,3k" el separador es decimal.
            return (float) str_replace(',', '.', $raw) * 1000;
        }

        $hasDot = str_contains($raw, '.');
        $hasComma = str_contains($raw, ',');

        if ($hasDot && $hasComma) {
            // "3.200.000,00" o "3,200,000.00": el último separador es el decimal.
            $decimal = strrpos($raw, ',') > strrpos($raw, '.') ? ',' : '.';
            $thousandsSep = $decimal === ',' ? '.' : ',';

            return (float) str_replace([$thousandsSep, $decimal], ['', '.'], $raw);
        }

        $sep = $hasDot ? '.' : ($hasComma ? ',' : null);
        if ($sep === null) {
            return (float) $raw;
        }

        // "57,000" o "3.000.000": separadores de miles. "3,5" o "14.50": decimal.
        if (substr_count($raw, $sep) > 1 || preg_match('/^\d{1,3}['.preg_quote($sep, '/').']\d{3}$/', $raw)) {
            return (float) str_replace($sep, '', $raw);
        }

        return (float) str_replace(',', '.', $raw);
    }
}
