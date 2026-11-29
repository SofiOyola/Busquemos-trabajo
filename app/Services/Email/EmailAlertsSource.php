<?php

namespace App\Services\Email;

use App\Models\EmailMessage;
use App\Services\Email\Parsers\AlertParser;
use App\Services\Email\Parsers\ComputrabajoAlertParser;
use App\Services\Email\Parsers\ElempleoAlertParser;
use App\Services\Email\Parsers\GetOnBoardAlertParser;
use App\Services\Email\Parsers\LinkedInAlertParser;
use App\Services\Email\Parsers\TorreAlertParser;
use App\Services\Sources\JobSource;
use Throwable;

/**
 * Vía B (plan, sección 2.2): lee la etiqueta de alertas y saca las vacantes de cada correo.
 * Guarda solo el id de cada correo procesado, nunca su contenido.
 * Si un parser no encuentra vacantes, el correo queda en estado "revisar".
 */
class EmailAlertsSource implements JobSource
{
    /** @var list<AlertParser> */
    private array $parsers;

    public function __construct(private readonly MailboxReader $mailbox, ?array $parsers = null)
    {
        $this->parsers = $parsers ?? [
            new LinkedInAlertParser,
            new ComputrabajoAlertParser,
            new ElempleoAlertParser,
            new TorreAlertParser,
            new GetOnBoardAlertParser,
        ];
    }

    public function key(): string
    {
        return 'email';
    }

    public function label(): string
    {
        return 'Alertas por correo';
    }

    public function method(): string
    {
        return 'email';
    }

    public function tracksRemovals(): bool
    {
        return false;
    }

    public function fetch(): iterable
    {
        foreach ($this->mailbox->fetch((int) config('busquemos.email.since_days', 3)) as $email) {
            if ($email->messageId === '' || EmailMessage::where('message_id', $email->messageId)->exists()) {
                continue;
            }

            $parser = collect($this->parsers)->first(fn (AlertParser $p) => $p->supports($email));
            $found = 0;
            $status = 'ok';
            $note = null;

            if ($parser === null) {
                $status = 'revisar';
                $note = 'Remitente sin parser: '.$this->domain($email->from);
            } else {
                try {
                    foreach ($parser->parse($email) as $vacancy) {
                        $found++;
                        yield $vacancy;
                    }
                    if ($found === 0) {
                        $status = 'revisar';
                        $note = "No se encontraron vacantes. Puede que {$parser->label()} haya cambiado el formato del correo.";
                    }
                } catch (Throwable $e) {
                    $status = 'revisar';
                    $note = 'Error al leer el correo: '.$e->getMessage();
                }
            }

            EmailMessage::create([
                'message_id' => $email->messageId,
                'sender' => $parser?->key() ?? $this->domain($email->from),
                'received_at' => $email->date,
                'vacancies_found' => $found,
                'status' => $status,
                'note' => $note,
            ]);
        }
    }

    private function domain(string $from): string
    {
        return mb_strtolower(substr(strrchr($from, '@') ?: $from, 1) ?: $from);
    }
}
