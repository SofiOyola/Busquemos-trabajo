<?php

use Illuminate\Support\Facades\Schedule;

/*
| Flujo diario (plan, sección 5.1). En el servidor basta con un cron que ejecute
| `php artisan schedule:run` cada minuto. Remotive permite máximo 4 consultas al día:
| aquí se hace 1.
*/
Schedule::command('jobs:import')
    ->dailyAt('07:00')
    ->timezone('America/Bogota')
    ->withoutOverlapping()
    ->onOneServer();

// Después de importar, la IA califica B, C y D de las vacantes nuevas (en cola).
Schedule::command('jobs:evaluate')
    ->dailyAt('07:30')
    ->timezone('America/Bogota')
    ->withoutOverlapping();
