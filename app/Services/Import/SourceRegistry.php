<?php

namespace App\Services\Import;

use App\Services\Email\EmailAlertsSource;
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
        'getonbrd_email' => 'getonbrd',
        'remotive' => 'portales_remotos',
        'himalayas' => 'portales_remotos',
        'linkedin' => 'linkedin',
        'computrabajo' => 'computrabajo',
        'elempleo' => 'elempleo',
        'torre' => 'torre',
        'email' => 'correo',
    ];

    public const LABELS = [
        'getonbrd' => 'Get on Board',
        'getonbrd_email' => 'Get on Board (correo)',
        'remotive' => 'Remotive',
        'himalayas' => 'Himalayas',
        'linkedin' => 'LinkedIn',
        'computrabajo' => 'Computrabajo',
        'elempleo' => 'elempleo',
        'torre' => 'Torre',
        'email' => 'Alertas por correo',
    ];

    /** Vía B: alertas por correo. Solo se activa si hay credenciales IMAP en .env. */
    public const EMAIL_SOURCE = EmailAlertsSource::class;

    /** @return list<string> */
    public function keys(): array
    {
        $keys = array_keys(self::API_SOURCES);
        if (config('busquemos.email.enabled')) {
            $keys[] = 'email';
        }

        return $keys;
    }

    public function make(string $key): JobSource
    {
        if ($key === 'email') {
            return app(self::EMAIL_SOURCE);
        }

        $class = self::API_SOURCES[$key] ?? throw new InvalidArgumentException("Fuente desconocida: {$key}. Opciones: ".implode(', ', [...array_keys(self::API_SOURCES), 'email']));

        return app($class);
    }
}
