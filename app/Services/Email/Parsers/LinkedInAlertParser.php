<?php

namespace App\Services\Email\Parsers;

/** Alertas de empleo de LinkedIn (jobalerts-noreply@linkedin.com). Links: /jobs/view/{id}. */
class LinkedInAlertParser extends LinkBasedAlertParser
{
    public function key(): string
    {
        return 'linkedin';
    }

    public function label(): string
    {
        return 'LinkedIn';
    }

    protected function senderDomains(): array
    {
        return ['linkedin.com'];
    }

    protected function jobLinkPattern(): string
    {
        return '#linkedin\.com/(?:comm/)?jobs/view/(\d+)#i';
    }

    protected function canonicalUrl(string $id, string $href): string
    {
        return "https://www.linkedin.com/jobs/view/{$id}/";
    }
}
