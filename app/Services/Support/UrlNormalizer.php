<?php

namespace App\Services\Support;

/** Quita parámetros de seguimiento (utm_*, trk, ref...) para comparar URLs (plan, sección 6.3). */
class UrlNormalizer
{
    private const TRACKING = ['/^utm_/i', '/^trk/i', '/^ref$/i', '/^refid$/i', '/^source$/i', '/^gclid$/i', '/^fbclid$/i', '/^mc_/i'];

    public static function normalize(string $url): string
    {
        $p = parse_url(trim($url));
        if ($p === false || ! isset($p['host'])) {
            return mb_strtolower(trim($url));
        }

        $host = preg_replace('/^www\./', '', mb_strtolower($p['host']));
        $path = rtrim($p['path'] ?? '', '/');

        $query = [];
        parse_str($p['query'] ?? '', $query);
        $query = array_filter($query, function ($k) {
            foreach (self::TRACKING as $re) {
                if (preg_match($re, (string) $k)) {
                    return false;
                }
            }

            return true;
        }, ARRAY_FILTER_USE_KEY);
        ksort($query);

        return $host.$path.($query ? '?'.http_build_query($query) : '');
    }

    /** Clave empresa + cargo + modalidad, sin tildes ni signos. */
    public static function dedupKey(?string $company, string $title, ?string $workMode): string
    {
        $fold = function (?string $s): string {
            $s = \Normalizer::normalize(mb_strtolower($s ?? ''), \Normalizer::FORM_D);
            $s = preg_replace('/\p{Mn}/u', '', $s);

            return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
        };

        return $fold($company).'|'.$fold($title).'|'.($workMode ?? '?');
    }
}
