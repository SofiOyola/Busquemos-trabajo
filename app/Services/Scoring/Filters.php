<?php

namespace App\Services\Scoring;

/**
 * Paso 1 de la metodología: filtros eliminatorios F1 (salario) y F2 (modalidad).
 * Una vacante sin salario publicado NO se descarta (se marca "preguntar salario").
 */
class Filters
{
    /** @param  list<string>  $hybridCities */
    public function __construct(
        private readonly float $minSalaryCop,
        private readonly array $hybridCities,
        private readonly bool $onsiteAllowed = false,
    ) {}

    public static function fromConfig(): self
    {
        $f = config('busquemos.scoring.filters');

        return new self(
            (float) $f['F1_min_salary_cop_month'],
            $f['F2_hybrid_allowed_cities'],
            (bool) $f['F2_onsite_allowed'],
        );
    }

    public function apply(?float $salaryCopMonth, ?string $workMode, ?string $location = null): FilterResult
    {
        $reasons = [];

        if ($salaryCopMonth !== null && $salaryCopMonth < $this->minSalaryCop) {
            $reasons['F1'] = sprintf(
                'F1: paga %s COP/mes, menos del mínimo de %s.',
                number_format($salaryCopMonth, 0, ',', '.'),
                number_format($this->minSalaryCop, 0, ',', '.'),
            );
        }

        if ($workMode === 'onsite' && ! $this->onsiteAllowed) {
            $reasons['F2'] = 'F2: es presencial.';
        } elseif ($workMode === 'hybrid' && ! $this->isAllowedHybridCity($location)) {
            $reasons['F2'] = 'F2: es híbrida fuera de '.implode(' / ', $this->hybridCities).'.';
        }

        return new FilterResult($reasons);
    }

    public function isAllowedHybridCity(?string $location): bool
    {
        if ($location === null) {
            return false;
        }
        $loc = $this->fold($location);
        foreach ($this->hybridCities as $city) {
            if (str_contains($loc, $this->fold($city))) {
                return true;
            }
        }

        return false;
    }

    private function fold(string $s): string
    {
        return mb_strtolower(preg_replace('/\p{Mn}/u', '', \Normalizer::normalize($s, \Normalizer::FORM_D)));
    }
}
