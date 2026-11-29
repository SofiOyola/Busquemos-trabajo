<?php

namespace Tests\Feature\Ai;

use Anthropic\Client;
use App\Services\Ai\AiException;
use App\Services\Ai\AiProvider;
use App\Services\Ai\ClaudeProvider;
use App\Services\Ai\OpenAiProvider;
use App\Services\Ai\PromptBuilder;
use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeAiProvider;
use Tests\TestCase;

class ProvidersTest extends TestCase
{
    private array $history = [];

    private function claudeWith(array $responses): ClaudeProvider
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        $client = new Client(apiKey: 'test-key', requestOptions: ['transporter' => new Guzzle(['handler' => $stack]), 'maxRetries' => 0]);

        return new ClaudeProvider($client, new PromptBuilder, 'claude-haiku-5-5', 'low');
    }

    private static function message(string $text, string $stop = 'end_turn'): Response
    {
        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-haiku-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stop, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 10],
        ]));
    }

    public function test_claude_usa_salida_estructurada_y_cache_del_prompt(): void
    {
        $provider = $this->claudeWith([self::message(json_encode(FakeAiProvider::base()))]);

        $e = $provider->evaluate("Cargo: Backend Jr\nDescripción: PHP y Laravel");

        $this->assertSame(4, $e->gradeRole);
        $this->assertSame('claude', $e->provider);

        $body = json_decode((string) $this->history[0]['request']->getBody(), true);
        $this->assertSame('claude-haiku-5-5', $body['model']);
        $this->assertSame('json_schema', $body['output_config']['format']['type']);
        $this->assertSame('low', $body['output_config']['effort']);
        $this->assertSame('ephemeral', $body['system'][0]['cache_control']['type']);
        $this->assertStringContainsString('perfil_de_la_candidata', $body['system'][0]['text']);
        $this->assertStringContainsString('Backend Jr', $body['messages'][0]['content']);
        $this->assertStringContainsString('test-key', $this->history[0]['request']->getHeaderLine('Authorization'));
    }

    public function test_claude_rechazo_o_respuesta_cortada_lanzan_error(): void
    {
        $this->expectException(AiException::class);
        $this->claudeWith([self::message('', 'refusal')])->evaluate('x');
    }

    public function test_openai_usa_json_schema_estricto(): void
    {
        Http::fake(['api.openai.com/*' => Http::response([
            'choices' => [['finish_reason' => 'stop', 'message' => ['content' => json_encode(FakeAiProvider::base()), 'refusal' => null]]],
        ])]);

        $e = (new OpenAiProvider(new PromptBuilder, 'sk-test', 'gpt-4o-mini'))->evaluate('Cargo: QA Jr');

        $this->assertSame('openai', $e->provider);
        Http::assertSent(fn ($req) => $req['response_format']['json_schema']['strict'] === true
            && $req['model'] === 'gpt-4o-mini'
            && $req->hasHeader('Authorization', 'Bearer sk-test'));
    }

    public function test_openai_sin_clave_avisa(): void
    {
        $this->expectException(AiException::class);
        (new OpenAiProvider(new PromptBuilder, '', 'gpt-4o-mini'))->evaluate('x');
    }

    public function test_el_proveedor_se_elige_con_ai_provider(): void
    {
        config(['busquemos.ai.provider' => 'openai']);
        $this->assertSame('openai', app(AiProvider::class)->name());

        config(['busquemos.ai.provider' => 'claude', 'busquemos.ai.claude.api_key' => 'k']);
        $this->assertSame('claude', app(AiProvider::class)->name());
    }
}
