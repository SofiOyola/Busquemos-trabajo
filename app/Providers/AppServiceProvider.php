<?php

namespace App\Providers;

use Anthropic\Client as AnthropicClient;
use App\Services\Ai\AiProvider;
use App\Services\Ai\ClaudeProvider;
use App\Services\Ai\OpenAiProvider;
use App\Services\Ai\PromptBuilder;
use App\Services\Email\ImapMailboxReader;
use App\Services\Email\MailboxReader;
use App\Services\Import\VacancyImporter;
use App\Services\Scoring\AlertDetector;
use App\Services\Scoring\CurrencyConverter;
use App\Services\Scoring\Filters;
use App\Services\Scoring\ScoreCalculator;
use App\Services\Scoring\VacancyScorer;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Los servicios de puntaje leen config/scoring.yaml y config/preferencias_busqueda.yaml.
        $this->app->bind(CurrencyConverter::class, fn () => CurrencyConverter::fromConfig());
        $this->app->bind(Filters::class, fn () => Filters::fromConfig());
        $this->app->bind(ScoreCalculator::class, fn () => ScoreCalculator::fromConfig());
        $this->app->bind(AlertDetector::class, fn () => AlertDetector::fromConfig());
        $this->app->bind(VacancyScorer::class, fn () => VacancyScorer::fromConfig());
        $this->app->bind(VacancyImporter::class, fn () => VacancyImporter::fromConfig());

        $this->app->bind(MailboxReader::class, fn () => new ImapMailboxReader(config('busquemos.email')));

        // IA intercambiable: AI_PROVIDER=claude | openai
        $this->app->bind(AiProvider::class, function ($app) {
            $cfg = config('busquemos.ai');

            return match ($cfg['provider']) {
                'openai' => new OpenAiProvider($app->make(PromptBuilder::class), (string) $cfg['openai']['api_key'], $cfg['openai']['model']),
                'claude' => new ClaudeProvider(
                    new AnthropicClient(apiKey: (string) $cfg['claude']['api_key'], requestOptions: ['maxRetries' => 2]),
                    $app->make(PromptBuilder::class),
                    $cfg['claude']['model'],
                    $cfg['claude']['effort'],
                ),
                default => throw new InvalidArgumentException("AI_PROVIDER desconocido: {$cfg['provider']}. Usa claude u openai."),
            };
        });
    }

    public function boot(): void
    {
        //
    }
}
