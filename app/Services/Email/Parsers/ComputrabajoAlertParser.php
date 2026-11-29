<?php

namespace App\Services\Email\Parsers;

/** Alertas de Computrabajo Colombia. Links: /ofertas-de-trabajo/oferta-de-trabajo-de-…-{ID hexadecimal}. */
class ComputrabajoAlertParser extends LinkBasedAlertParser
{
    public function key(): string
    {
        return 'computrabajo';
    }

    public function label(): string
    {
        return 'Computrabajo';
    }

    protected function senderDomains(): array
    {
        return ['computrabajo.com', 'computrabajo.com.co'];
    }

    protected function jobLinkPattern(): string
    {
        return '#computrabajo\.com(?:\.co)?/ofertas-de-trabajo/oferta-de-trabajo-de-[a-z0-9\-]*?-([0-9A-F]{20,40})#i';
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
