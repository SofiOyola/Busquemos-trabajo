<?php

namespace App\Services\Email\Parsers;

/** Alertas de elempleo.com. Links: /co/ofertas-trabajo/{slug}-{id numérico}. */
class ElempleoAlertParser extends LinkBasedAlertParser
{
    public function key(): string
    {
        return 'elempleo';
    }

    public function label(): string
    {
        return 'elempleo';
    }

    protected function senderDomains(): array
    {
        return ['elempleo.com'];
    }

    protected function jobLinkPattern(): string
    {
        return '#elempleo\.com/co/ofertas-trabajo/[a-z0-9\-]*?-(\d{6,})#i';
    }

    protected function canonicalUrl(string $id, string $href): string
    {
        return strtok($href, '?#') ?: $href;
    }

    protected function dollarSignCurrency(): string
    {
        return 'COP';
    }
}
