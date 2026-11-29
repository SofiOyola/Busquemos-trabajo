<?php

namespace App\Services\Email\Parsers;

use App\Data\VacancyData;
use App\Services\Email\RawEmail;
use App\Services\Scoring\SalaryTextParser;
use DOMDocument;
use DOMElement;
use DOMXPath;

/**
 * Base para leer correos de alertas: cada vacante es un link con un patrón conocido.
 * Se agrupan los links por id de vacante y se lee el texto del bloque que la contiene
 * (cargo, empresa, ubicación, salario). Los correos traen poca información, así que
 * las vacantes quedan como "evaluación parcial".
 */
abstract class LinkBasedAlertParser implements AlertParser
{
    /** Dominios del remitente. */
    abstract protected function senderDomains(): array;

    /** Regex del link de una vacante; el grupo 1 es el id. */
    abstract protected function jobLinkPattern(): string;

    /** URL limpia a partir del link del correo (sin rastreo). */
    abstract protected function canonicalUrl(string $id, string $href): string;

    /** Moneda que significa "$" en este portal. */
    protected function dollarSignCurrency(): string
    {
        return 'USD';
    }

    /** Textos de botones o pies que no son datos de la vacante. */
    protected function noise(): array
    {
        return ['ver empleo', 'ver oferta', 'view job', 'apply', 'postúlate', 'postularme', 'ver más', 'see more', 'ver todos', 'see all jobs', 'easy apply', 'solicitud sencilla'];
    }

    public function supports(RawEmail $email): bool
    {
        $from = mb_strtolower($email->from);
        foreach ($this->senderDomains() as $d) {
            if (str_ends_with($from, '@'.$d) || str_ends_with($from, '.'.$d)) {
                return true;
            }
        }

        return false;
    }

    public function parse(RawEmail $email): array
    {
        if (trim($email->html) === '') {
            return [];
        }

        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$email->html, LIBXML_NONET | LIBXML_NOERROR);
        libxml_clear_errors();
        $xpath = new DOMXPath($dom);

        /** @var array<string, list<DOMElement>> $byId */
        $byId = [];
        foreach ($xpath->query('//a[@href]') as $a) {
            /** @var DOMElement $a */
            $href = html_entity_decode($a->getAttribute('href'));
            if (preg_match($this->jobLinkPattern(), $href, $m)) {
                $byId[$m[1]][] = $a;
            }
        }

        $jobs = [];
        foreach ($byId as $id => $anchors) {
            $lines = $this->blockLines($anchors[0], (string) $id);
            $title = $this->title($anchors, $lines);
            if ($title === null) {
                continue;
            }
            $rest = array_values(array_filter($lines, fn ($l) => $l !== $title));
            $jobs[] = $this->build((string) $id, html_entity_decode($anchors[0]->getAttribute('href')), $title, $rest, $email);
        }

        return $jobs;
    }

    /** @param  list<string>  $lines */
    protected function build(string $id, string $href, string $title, array $lines, RawEmail $email): VacancyData
    {
        [$company, $location] = $this->companyAndLocation($lines);
        $salaryLine = collect($lines)->first(fn ($l) => preg_match('/\$|usd|cop|salario|salary/i', $l) && preg_match('/\d/', $l));
        $salary = $salaryLine ? (new SalaryTextParser)->parse($salaryLine) : null;
        // En portales colombianos "$" son pesos, salvo que diga USD.
        if ($salary && $salary['currency'] === 'USD' && $this->dollarSignCurrency() !== 'USD' && ! preg_match('/usd|us\$|d[oó]lar/i', $salaryLine)) {
            $salary['currency'] = $this->dollarSignCurrency();
            $salary['period_inferred'] = false;
        }
        $workMode = $this->workMode(implode(' ', $lines));

        return new VacancyData(
            source: $this->key(),
            sourceMethod: 'email',
            externalId: $id,
            title: $title,
            company: $company,
            url: $this->canonicalUrl($id, $href),
            location: $location,
            workMode: $workMode,
            salaryMin: $salary['min'] ?? null,
            salaryMax: $salary['max'] ?? null,
            currency: $salary['currency'] ?? null,
            salaryPeriod: $salary['period'] ?? null,
            salaryText: $salaryLine,
            publishedAt: $email->date,
            description: null,
            partial: true,
            salaryPeriodInferred: $salary['period_inferred'] ?? false,
        );
    }

    /**
     * Sube desde el link hasta el bloque más grande que solo contiene esta vacante.
     *
     * @return list<string>
     */
    protected function blockLines(DOMElement $anchor, string $id): array
    {
        $node = $anchor;
        $best = $anchor;
        while ($node->parentNode instanceof DOMElement) {
            $parent = $node->parentNode;
            $otherJobs = false;
            foreach ($parent->getElementsByTagName('a') as $a) {
                if (preg_match($this->jobLinkPattern(), html_entity_decode($a->getAttribute('href')), $m) && $m[1] !== $id) {
                    $otherJobs = true;
                    break;
                }
            }
            if ($otherJobs || in_array($parent->nodeName, ['body', 'html'], true)) {
                break;
            }
            $best = $parent;
            $node = $parent;
        }

        return $this->lines($best);
    }

    /** @return list<string> */
    protected function lines(DOMElement $el): array
    {
        $html = $el->ownerDocument->saveHTML($el);
        $html = preg_replace('/<(br|\/p|\/div|\/td|\/tr|\/li|\/h\d|\/a|\/span)\b[^>]*>/i', "$0\n", $html);
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $noise = $this->noise();

        return array_values(array_unique(array_filter(
            array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), explode("\n", $text)),
            fn ($l) => $l !== '' && mb_strlen($l) < 160 && ! in_array(mb_strtolower($l), $noise, true),
        )));
    }

    /** @param  list<DOMElement>  $anchors @param list<string> $lines */
    protected function title(array $anchors, array $lines): ?string
    {
        $noise = $this->noise();
        foreach ($anchors as $a) {
            $t = trim(preg_replace('/\s+/u', ' ', $a->textContent));
            if ($t !== '' && mb_strlen($t) > 3 && ! in_array(mb_strtolower($t), $noise, true)) {
                return $t;
            }
        }

        return $lines[0] ?? null;
    }

    /**
     * "Empresa · Ciudad" en una línea, o empresa y ubicación en dos líneas.
     *
     * @param  list<string>  $lines
     * @return array{0: ?string, 1: ?string}
     */
    protected function companyAndLocation(array $lines): array
    {
        $lines = array_values(array_filter($lines, fn ($l) => ! preg_match('/\$|salario|salary|hace \d|ago|publicad|posted|\d+ (applicants|solicitudes)/iu', $l)));
        if ($lines === []) {
            return [null, null];
        }
        if (preg_match('/^(.+?)\s+[·•|\-–]\s+(.+)$/u', $lines[0], $m)) {
            return [trim($m[1]), trim($m[2])];
        }

        return [$lines[0], $lines[1] ?? null];
    }

    protected function workMode(string $text): ?string
    {
        $t = mb_strtolower($text);

        return match (true) {
            (bool) preg_match('/h[ií]brid[oa]?|hybrid/u', $t) => 'hybrid',
            (bool) preg_match('/remot[oa]|remote|teletrabajo/u', $t) => 'remote',
            (bool) preg_match('/presencial|on-?site|in office/u', $t) => 'onsite',
            default => null,
        };
    }
}
