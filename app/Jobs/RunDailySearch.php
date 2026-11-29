<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Artisan;

/** Botón "Buscar ahora": importa de todas las fuentes y manda a evaluar las nuevas. */
class RunDailySearch implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $uniqueFor = 600;

    public int $timeout = 900;

    public function handle(): void
    {
        Artisan::call('jobs:import', ['--show' => 0]);
        Artisan::call('jobs:evaluate');
    }
}
