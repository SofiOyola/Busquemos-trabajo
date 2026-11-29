<?php

namespace App\Services\Sources;

use App\Data\VacancyData;

/**
 * Una fuente de vacantes permitida (API pública, RSS o correo).
 * Ninguna fuente inicia sesión en una plataforma ni lee páginas con robots.
 */
interface JobSource
{
    /** Identificador corto: getonbrd, remotive, himalayas... */
    public function key(): string;

    /** Nombre para mostrar junto a cada vacante (atribución obligatoria). */
    public function label(): string;

    /** api | rss | email | manual | extension */
    public function method(): string;

    /**
     * true si cada ejecución trae TODAS las vacantes publicadas, de modo que las que faltan
     * se pueden marcar como retiradas (APIs). Los correos no cumplen esto.
     */
    public function tracksRemovals(): bool;

    /** @return iterable<VacancyData> */
    public function fetch(): iterable;
}
