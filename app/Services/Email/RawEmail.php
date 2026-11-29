<?php

namespace App\Services\Email;

use Carbon\CarbonImmutable;

/** Un correo leído del buzón. Solo vive en memoria: no se guarda el cuerpo. */
final class RawEmail
{
    public function __construct(
        public readonly string $messageId,
        public readonly string $from,
        public readonly string $subject,
        public readonly ?CarbonImmutable $date,
        public readonly string $html,
        public readonly string $text = '',
    ) {}
}
