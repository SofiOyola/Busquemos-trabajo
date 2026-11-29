<?php

namespace App\Services\Email;

use Carbon\CarbonImmutable;
use RuntimeException;
use Webklex\PHPIMAP\ClientManager;

/**
 * Lee por IMAP (p. ej. Gmail con una contraseña de aplicación) SOLO la carpeta/etiqueta de alertas.
 * Usa `leaveUnread()` para no cambiar el estado de los correos.
 */
class ImapMailboxReader implements MailboxReader
{
    public function __construct(private readonly array $config) {}

    public function fetch(int $sinceDays): iterable
    {
        if (($this->config['username'] ?? '') === '' || ($this->config['password'] ?? '') === '') {
            throw new RuntimeException('Faltan IMAP_USERNAME o IMAP_PASSWORD en .env.');
        }

        $client = (new ClientManager)->make([
            'host' => $this->config['host'],
            'port' => (int) $this->config['port'],
            'encryption' => $this->config['encryption'],
            'validate_cert' => true,
            'username' => $this->config['username'],
            'password' => $this->config['password'],
            'protocol' => 'imap',
        ]);
        $client->connect();

        try {
            $folder = $client->getFolderByPath($this->config['folder']);
            if ($folder === null) {
                throw new RuntimeException("No existe la etiqueta o carpeta \"{$this->config['folder']}\" en el correo.");
            }

            $messages = $folder->query()
                ->whereSince(CarbonImmutable::now()->subDays($sinceDays)->toDateString())
                ->leaveUnread()
                ->get();

            foreach ($messages as $m) {
                $from = $m->getFrom()->first();
                $date = $m->getDate()->first();

                yield new RawEmail(
                    messageId: (string) $m->getMessageId(),
                    from: (string) ($from->mail ?? ''),
                    subject: (string) $m->getSubject(),
                    date: $date ? CarbonImmutable::instance($date->toDate()) : null,
                    html: $m->hasHTMLBody() ? $m->getHTMLBody() : '',
                    text: $m->getTextBody(),
                );
            }
        } finally {
            $client->disconnect();
        }
    }
}
