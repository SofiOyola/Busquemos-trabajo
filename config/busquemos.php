<?php

use Symfony\Component\Yaml\Yaml;

$load = static fn (string $file): array => Yaml::parseFile(__DIR__.'/'.$file) ?? [];

return [
    'preferences' => $load('preferencias_busqueda.yaml'),
    'scoring' => $load('scoring.yaml'),

    // Tasa USD→COP. En la semana 2 se actualizará cada día de forma automática.
    'usd_cop_rate' => (float) env('USD_COP_RATE', 4000),

    'sources' => [
        'getonbrd' => [
            'base_url' => 'https://www.getonbrd.com/api/v0',
            // Hasta 20 consultas cada 5 s. Una consulta por búsqueda, con pausa entre ellas.
            'queries' => ['junior', 'trainee', 'practicante', 'laravel', 'php', 'backend'],
            'per_page' => 50,
            'max_pages' => 2,
            'pause_ms' => 300,
        ],
        'remotive' => [
            'base_url' => 'https://remotive.com/api',
            // Remotive: máximo 4 consultas al día. Hacemos 1 sola, por categoría.
            'category' => 'software-dev',
            'limit' => 200,
        ],
        'himalayas' => [
            'base_url' => 'https://himalayas.app/jobs/api',
            // Datos refrescados cada 24 h: basta una pasada diaria.
            'queries' => ['developer', 'software engineer', 'qa', 'data analyst'],
            'seniority' => 'Entry-level',
            'max_pages' => 2,
            'pause_ms' => 500,
        ],
    ],

    'http' => [
        'timeout' => 30,
        'user_agent' => 'BusquemosTrabajo/0.1 (proyecto personal de portafolio)',
    ],
];
