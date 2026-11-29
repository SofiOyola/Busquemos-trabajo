<?php

namespace App\Services\Email\Parsers;

use App\Data\VacancyData;
use App\Services\Email\RawEmail;

interface AlertParser
{
    /** Clave de la fuente: linkedin, computrabajo, elempleo, torre, getonbrd_email. */
    public function key(): string;

    public function label(): string;

    public function supports(RawEmail $email): bool;

    /** @return list<VacancyData> */
    public function parse(RawEmail $email): array;
}
