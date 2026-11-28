<?php

namespace App\Providers;

use App\Services\Import\VacancyImporter;
use App\Services\Scoring\AlertDetector;
use App\Services\Scoring\CurrencyConverter;
use App\Services\Scoring\Filters;
use App\Services\Scoring\ScoreCalculator;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Los servicios de puntaje leen config/scoring.yaml y config/preferencias_busqueda.yaml.
        $this->app->bind(CurrencyConverter::class, fn () => CurrencyConverter::fromConfig());
        $this->app->bind(Filters::class, fn () => Filters::fromConfig());
        $this->app->bind(ScoreCalculator::class, fn () => ScoreCalculator::fromConfig());
        $this->app->bind(AlertDetector::class, fn () => AlertDetector::fromConfig());
        $this->app->bind(VacancyImporter::class, fn () => VacancyImporter::fromConfig());
    }

    public function boot(): void
    {
        //
    }
}
