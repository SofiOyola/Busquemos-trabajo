<?php

namespace App\Services\Dedup;

use App\Models\Vacancy;
use App\Services\Support\UrlNormalizer;

/**
 * Deduplicación entre fuentes (plan, sección 6.3):
 * 1. URL normalizada · 2. fuente + id externo (lo garantiza la base de datos) ·
 * 3. empresa + cargo + modalidad · 4. misma empresa y títulos muy parecidos.
 * La primera vacante que llegó queda como original; las demás apuntan a ella y le suman su link.
 */
class Deduplicator
{
    public function __construct(private readonly float $titleSimilarity = 90.0) {}

    public function findOriginal(Vacancy $v): ?Vacancy
    {
        $candidates = Vacancy::query()
            ->whereKeyNot($v->id)
            ->where('source_id', '!=', $v->source_id)
            ->whereNull('duplicate_of_id')
            ->whereNull('removed_at')
            ->where('id', '<', $v->id ?? PHP_INT_MAX);

        if ($hit = (clone $candidates)->where('normalized_url', $v->normalized_url)->orderBy('id')->first()) {
            return $hit;
        }

        if ($v->company === null) {
            return null; // sin empresa no hay forma segura de comparar
        }

        if ($hit = (clone $candidates)->where('dedup_key', $v->dedup_key)->orderBy('id')->first()) {
            return $hit;
        }

        $companyKey = explode('|', $v->dedup_key)[0];
        $title = explode('|', $v->dedup_key)[1] ?? '';
        foreach ((clone $candidates)->where('dedup_key', 'like', $companyKey.'|%')->orderBy('id')->limit(50)->get() as $c) {
            similar_text($title, explode('|', $c->dedup_key)[1] ?? '', $pct);
            if ($pct >= $this->titleSimilarity) {
                return $c;
            }
        }

        return null;
    }

    /** Marca la vacante como duplicada y lleva su link a la original. Devuelve la original, o null. */
    public function link(Vacancy $v): ?Vacancy
    {
        $original = $this->findOriginal($v);
        if ($original === null) {
            if ($v->duplicate_of_id !== null) {
                $v->update(['duplicate_of_id' => null]);
            }

            return null;
        }

        $v->update(['duplicate_of_id' => $original->id]);
        $original->links()->updateOrCreate(
            ['source_id' => $v->source_id],
            ['external_id' => $v->external_id, 'url' => $v->url],
        );

        // Si la original no tenía descripción (p. ej. llegó por correo) y esta sí, se la pasamos.
        if ($original->description === null && $v->description !== null) {
            $original->update([
                'description' => $v->description,
                'description_hash' => $v->description_hash,
                'partial' => false,
            ]);
        }

        return $original;
    }

    public static function keyFor(?string $company, string $title, ?string $mode): string
    {
        return UrlNormalizer::dedupKey($company, $title, $mode);
    }
}
