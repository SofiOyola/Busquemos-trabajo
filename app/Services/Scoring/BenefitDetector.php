<?php

namespace App\Services\Scoring;

/**
 * Detección preliminar de beneficios por palabras clave (criterio E).
 * En la semana 2 la IA hará la extracción; esto sirve mientras tanto y como respaldo.
 */
class BenefitDetector
{
    private const PATTERNS = [
        'salud' => '/seguro (m[eé]dico|de salud|de vida y salud)|medicina prepagada|prepagada|\beps\b|health (insurance|coverage|care benefits)|medical insurance|dental/u',
        'vacaciones' => '/vacaciones (pagadas|adicionales|extra)|d[ií]as libres|paid time off|\bpto\b|paid vacation|vacation days|unlimited vacation/u',
        'horario_flexible' => '/horario flexible|flexibilidad horaria|flexible (hours|schedule|working hours)|async(hronous)? work/u',
        'auxilio_internet' => '/auxilio (de )?(internet|conectividad)|internet allowance|home office (stipend|allowance)|equipment (stipend|provided)|laptop (provided|stipend)|computador|equipo de trabajo/u',
    ];

    /** Claves de perks de Get on Board → beneficio. Se compara por fragmentos para tolerar cambios de nombre. */
    private const PERK_FRAGMENTS = [
        'salud' => ['health', 'dental', 'medical', 'life_insurance'],
        'vacaciones' => ['vacation', 'day_off', 'time_off', 'holiday'],
        'horario_flexible' => ['flexible'],
        'auxilio_internet' => ['computer', 'internet', 'equipment', 'home_office'],
    ];

    /** @return list<string> */
    public function fromText(?string $text): array
    {
        if ($text === null || $text === '') {
            return [];
        }
        $plain = mb_strtolower(html_entity_decode(strip_tags($text)));

        return array_keys(array_filter(self::PATTERNS, fn ($re) => preg_match($re, $plain) === 1));
    }

    /** @param  list<string>  $perks @return list<string> */
    public function fromPerks(array $perks): array
    {
        $found = [];
        foreach (self::PERK_FRAGMENTS as $benefit => $fragments) {
            foreach ($perks as $perk) {
                foreach ($fragments as $f) {
                    if (str_contains(strtolower($perk), $f)) {
                        $found[$benefit] = true;
                    }
                }
            }
        }

        return array_keys($found);
    }
}
