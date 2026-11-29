<?php

namespace App\Services\Sources;

use App\Services\Sources\Exceptions\RateLimited;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

abstract class HttpSource implements JobSource
{
    public function method(): string
    {
        return 'api';
    }

    public function tracksRemovals(): bool
    {
        return true;
    }

    /** Horas mínimas entre consultas, para respetar los límites de cada API. */
    public function minHoursBetweenRuns(): int
    {
        return 0;
    }

    protected function http(): PendingRequest
    {
        return Http::timeout(config('busquemos.http.timeout', 30))
            ->withUserAgent(config('busquemos.http.user_agent'))
            ->acceptJson();
    }

    /** Si la API responde 429, se detiene y no insiste (plan, sección 8). */
    protected function getJson(string $url, array $query = []): array
    {
        /** @var Response $res */
        $res = $this->http()->get($url, $query);

        if ($res->status() === 429) {
            throw new RateLimited("{$this->label()} respondió 429 (límite de consultas). Se reintenta en la próxima ejecución.");
        }

        $res->throw();

        return $res->json() ?? [];
    }

    protected function pause(int $ms): void
    {
        if ($ms > 0 && ! app()->runningUnitTests()) {
            usleep($ms * 1000);
        }
    }

    protected static function plain(?string $html): ?string
    {
        if ($html === null || trim($html) === '') {
            return null;
        }
        $text = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/li|\/h\d)\s*\/?>/i', "\n", $html)), ENT_QUOTES | ENT_HTML5);

        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text)));
    }
}
