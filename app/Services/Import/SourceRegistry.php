<?php

namespace App\Services\Import;

use App\Services\Sources\GetOnBoardSource;
use App\Services\Sources\HimalayasSource;
use App\Services\Sources\JobSource;
use App\Services\Sources\RemotiveSource;
use InvalidArgumentException;

class SourceRegistry
{
    /** Fuentes de la vía A (APIs). Las de correo llegan en la semana 2. */
    public const API_SOURCES = [
        'getonbrd' => GetOnBoardSource::class,
        'remotive' => RemotiveSource::class,
        'himalayas' => HimalayasSource::class,
    ];

    /** Grupo = tarjeta del dashboard. */
    public const GROUPS = [
        'getonbrd' => 'getonbrd',
        'remotive' => 'portales_remotos',
        'himalayas' => 'portales_remotos',
    ];

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys(self::API_SOURCES);
    }

    public function make(string $key): JobSource
    {
        $class = self::API_SOURCES[$key] ?? throw new InvalidArgumentException("Fuente desconocida: {$key}. Opciones: ".implode(', ', $this->keys()));

        return app($class);
    }
}
