<?php

namespace App\Services\Ai;

use InvalidArgumentException;

/**
 * Lo que devuelve la IA sobre una vacante (plan, sección 4.5).
 * La IA solo extrae datos y califica B, C y D con una frase de evidencia; la suma la hace el código.
 */
final class AiEvaluation
{
    public const BENEFITS = ['salud', 'vacaciones', 'horario_flexible', 'auxilio_internet'];

    /**
     * @param  list<string>  $countryRestriction
     * @param  list<string>  $benefits
     * @param  list<string>  $requirementsMet
     * @param  list<string>  $requirementsMissing
     */
    public function __construct(
        public readonly ?string $salaryText,
        public readonly ?float $salaryMin,
        public readonly ?float $salaryMax,
        public readonly ?string $currency,
        public readonly ?string $salaryPeriod,
        public readonly ?string $workMode,
        public readonly ?string $location,
        public readonly array $countryRestriction,
        public readonly ?int $yearsExperienceRequired,
        public readonly array $benefits,
        public readonly int $gradeRole,
        public readonly string $evidenceRole,
        public readonly int $gradeLevel,
        public readonly string $evidenceLevel,
        public readonly int $gradeGrowth,
        public readonly string $evidenceGrowth,
        public readonly array $requirementsMet,
        public readonly array $requirementsMissing,
        public readonly string $provider = '',
        public readonly string $model = '',
    ) {}

    /** Valida y normaliza la respuesta JSON. Falla si falta algo obligatorio o una nota está fuera de rango. */
    public static function fromArray(array $d, string $provider = '', string $model = ''): self
    {
        foreach (['grade_role', 'grade_level', 'grade_growth'] as $k) {
            if (! isset($d[$k]) || ! is_int($d[$k]) || $d[$k] < 0 || $d[$k] > 4) {
                throw new InvalidArgumentException("Respuesta de IA inválida: {$k} debe ser un entero de 0 a 4.");
            }
        }
        foreach (['evidence_role', 'evidence_level', 'evidence_growth'] as $k) {
            if (! isset($d[$k]) || ! is_string($d[$k]) || trim($d[$k]) === '') {
                throw new InvalidArgumentException("Respuesta de IA inválida: falta la evidencia {$k}.");
            }
        }

        $enum = fn ($v, array $allowed) => in_array($v, $allowed, true) ? $v : null;
        $num = fn ($v) => is_numeric($v) && $v > 0 ? (float) $v : null;
        $list = fn ($v) => array_values(array_filter(is_array($v) ? $v : [], 'is_string'));

        return new self(
            salaryText: self::str($d['salary_text'] ?? null),
            salaryMin: $num($d['salary_min'] ?? null),
            salaryMax: $num($d['salary_max'] ?? null),
            currency: ($c = self::str($d['currency'] ?? null)) ? strtoupper($c) : null,
            salaryPeriod: $enum($d['salary_period'] ?? null, ['month', 'year', 'hour']),
            workMode: $enum($d['work_mode'] ?? null, ['remote', 'hybrid', 'onsite']),
            location: self::str($d['location'] ?? null),
            countryRestriction: $list($d['country_restriction'] ?? []),
            yearsExperienceRequired: isset($d['years_experience_required']) && is_numeric($d['years_experience_required']) ? (int) $d['years_experience_required'] : null,
            benefits: array_values(array_intersect($list($d['benefits'] ?? []), self::BENEFITS)),
            gradeRole: $d['grade_role'],
            evidenceRole: trim($d['evidence_role']),
            gradeLevel: $d['grade_level'],
            evidenceLevel: trim($d['evidence_level']),
            gradeGrowth: $d['grade_growth'],
            evidenceGrowth: trim($d['evidence_growth']),
            requirementsMet: $list($d['requirements_met'] ?? []),
            requirementsMissing: $list($d['requirements_missing'] ?? []),
            provider: $provider,
            model: $model,
        );
    }

    private static function str(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }

    /** Esquema JSON común para Claude y OpenAI (todos los campos obligatorios; null cuando no aparece). */
    public static function jsonSchema(): array
    {
        $nullableString = ['type' => ['string', 'null']];
        $nullableNumber = ['type' => ['number', 'null']];
        $grade = ['type' => 'integer', 'enum' => [0, 1, 2, 3, 4]];
        $strings = ['type' => 'array', 'items' => ['type' => 'string']];

        $props = [
            'salary_text' => $nullableString + ['description' => 'Salario tal como aparece en la vacante, o null.'],
            'salary_min' => $nullableNumber,
            'salary_max' => $nullableNumber,
            'currency' => $nullableString + ['description' => 'Código ISO: USD, COP, EUR... o null.'],
            'salary_period' => ['type' => ['string', 'null'], 'enum' => ['month', 'year', 'hour', null]],
            'work_mode' => ['type' => ['string', 'null'], 'enum' => ['remote', 'hybrid', 'onsite', null]],
            'location' => $nullableString,
            'country_restriction' => $strings + ['description' => 'Países donde hay que vivir para un trabajo remoto. Vacío si es global.'],
            'years_experience_required' => ['type' => ['integer', 'null']],
            'benefits' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => self::BENEFITS]],
            'grade_role' => $grade,
            'evidence_role' => ['type' => 'string'],
            'grade_level' => $grade,
            'evidence_level' => ['type' => 'string'],
            'grade_growth' => $grade,
            'evidence_growth' => ['type' => 'string'],
            'requirements_met' => $strings,
            'requirements_missing' => $strings,
        ];

        return [
            'type' => 'object',
            'properties' => $props,
            'required' => array_keys($props),
            'additionalProperties' => false,
        ];
    }
}
