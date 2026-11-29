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

    // IA intercambiable: claude | openai. Se usa un modelo pequeño y barato (plan, sección 4.6).
    'ai' => [
        'provider' => env('AI_PROVIDER', 'claude'),
        'claude' => [
            'api_key' => env('ANTHROPIC_API_KEY', ''),
            'model' => env('CLAUDE_MODEL', 'claude-haiku-5-5'),
            'effort' => env('CLAUDE_EFFORT', 'low'),
        ],
        'openai' => [
            'model' => env('OPENAI_MODEL', 'gpt-4o-mini'),
            'api_key' => env('OPENAI_API_KEY', ''),
        ],
        // Máximo de vacantes evaluadas por ejecución, para controlar el gasto.
        'max_per_run' => (int) env('AI_MAX_PER_RUN', 60),
    ],

    // Vía B: alertas por correo (IMAP). Gmail: imap.gmail.com, contraseña de aplicación y la etiqueta como carpeta.
    'email' => [
        'enabled' => env('IMAP_USERNAME', '') !== '',
        'host' => env('IMAP_HOST', 'imap.gmail.com'),
        'port' => env('IMAP_PORT', 993),
        'encryption' => env('IMAP_ENCRYPTION', 'ssl'),
        'username' => env('IMAP_USERNAME', ''),
        'password' => env('IMAP_PASSWORD', ''),
        'folder' => env('IMAP_FOLDER', 'alertas-empleo'),
        'since_days' => (int) env('IMAP_SINCE_DAYS', 3),
    ],

    'http' => [
        'timeout' => 30,
        'user_agent' => 'BusquemosTrabajo/0.1 (proyecto personal de portafolio)',
    ],
];
