<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use JsonException;

/**
 * OpenAI (Chat Completions) con `response_format: json_schema` estricto, para comparar calidad y costo.
 */
class OpenAiProvider implements AiProvider
{
    public function __construct(
        private readonly PromptBuilder $prompts,
        private readonly string $apiKey,
        private readonly string $model,
        private readonly string $baseUrl = 'https://api.openai.com/v1',
    ) {}

    public function name(): string
    {
        return 'openai';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function evaluate(string $vacancyText): AiEvaluation
    {
        if ($this->apiKey === '') {
            throw new AiException('Falta OPENAI_API_KEY en .env.');
        }

        try {
            $res = Http::withToken($this->apiKey)
                ->timeout(60)
                ->post($this->baseUrl.'/chat/completions', [
                    'model' => $this->model,
                    'messages' => [
                        ['role' => 'system', 'content' => $this->prompts->system()],
                        ['role' => 'user', 'content' => $this->prompts->user($vacancyText)],
                    ],
                    'response_format' => [
                        'type' => 'json_schema',
                        'json_schema' => ['name' => 'evaluacion_vacante', 'strict' => true, 'schema' => AiEvaluation::jsonSchema()],
                    ],
                ])
                ->throw();
        } catch (RequestException $e) {
            throw new AiException('OpenAI no respondió: '.$e->getMessage(), previous: $e);
        }

        $choice = $res->json('choices.0');
        if (($choice['message']['refusal'] ?? null) !== null) {
            throw new AiException('OpenAI rechazó evaluar esta vacante.');
        }
        if (($choice['finish_reason'] ?? null) === 'length') {
            throw new AiException('La respuesta de OpenAI quedó cortada.');
        }

        try {
            $data = json_decode((string) ($choice['message']['content'] ?? ''), true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new AiException('OpenAI devolvió un JSON inválido.', previous: $e);
        }

        return AiEvaluation::fromArray($data, $this->name(), $this->model);
    }
}
