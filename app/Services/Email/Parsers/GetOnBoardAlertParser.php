<?php

namespace App\Services\Email\Parsers;

/** Alertas por correo de Get on Board. Links: getonbrd.com/jobs/{slug}. Se agrupan con las de la API. */
class GetOnBoardAlertParser extends LinkBasedAlertParser
{
    public function key(): string
    {
        return 'getonbrd_email';
    }

    public function label(): string
    {
        return 'Get on Board (correo)';
    }

    protected function senderDomains(): array
    {
        return ['getonbrd.com', 'getonboard.com'];
    }

    protected function jobLinkPattern(): string
    {
        return '#getonbrd\.com/jobs/(?:[a-z\-]+/)?([a-z0-9\-]+-[a-z0-9]{4})\b#i';
    }

    protected function canonicalUrl(string $id, string $href): string
    {
        return "https://www.getonbrd.com/jobs/{$id}";
    }
}
