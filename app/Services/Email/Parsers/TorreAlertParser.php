<?php

namespace App\Services\Email\Parsers;

/** Alertas de Torre. Links: torre.ai/post/{id}. */
class TorreAlertParser extends LinkBasedAlertParser
{
    public function key(): string
    {
        return 'torre';
    }

    public function label(): string
    {
        return 'Torre';
    }

    protected function senderDomains(): array
    {
        return ['torre.ai', 'torre.co'];
    }

    protected function jobLinkPattern(): string
    {
        return '#torre\.(?:ai|co)/(?:[a-z]{2}/)?(?:post|jobs)/([A-Za-z0-9]+)#i';
    }

    protected function canonicalUrl(string $id, string $href): string
    {
        return "https://torre.ai/post/{$id}";
    }
}
