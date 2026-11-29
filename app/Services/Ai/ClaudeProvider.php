<?php

namespace App\Services\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIException;
use JsonException;

/**
 * Claude (Anthropic) con salidas estructuradas: la respuesta siempre cumple el esquema JSON.
 * Las instrucciones y el perfil van en `system` con caché, así cada vacante solo paga su propio texto.
 */
class ClaudeProvider implements AiProvider
{
    public function __construct(
        private readonly Client $client,
        private readonly PromptBuilder $prompts,
        private readonly string $model,
        private readonly string $effort = 'low',
        private readonly int $maxTokens = 4000,
    ) {}

    public function name(): string
    {
        return 'claude';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function evaluate(string $vacancyText): AiEvaluation
    {
        try {
            $message = $this->client->messages->create(
                model: $this->model,
                maxTokens: $this->maxTokens,
                system: [
                    ['type' => 'text', 'text' => $this->prompts->system(), 'cacheControl' => ['type' => 'ephemeral']],
                ],
                messages: [
                    ['role' => 'user', 'content' => $this->prompts->user($vacancyText)],
                ],
                outputConfig: [
                    'effort' => $this->effort,
                    'format' => ['type' => 'json_schema', 'schema' => AiEvaluation::jsonSchema()],
                ],
            );
        } catch (APIException $e) {
            throw new AiException('Claude no respondió: '.$e->getMessage(), previous: $e);
        }

        if ($message->stopReason === 'refusal') {
            throw new AiException('Claude rechazó evaluar esta vacante.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new AiException('La respuesta de Claude quedó cortada (max_tokens).');
        }

        $text = null;
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text = $block->text;
                break;
            }
        }

        try {
            $data = json_decode((string) $text, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new AiException('Claude devolvió un JSON inválido.', previous: $e);
        }

        return AiEvaluation::fromArray($data, $this->name(), $this->model);
    }
}
