<?php

namespace App\Services\Email;

interface MailboxReader
{
    /**
     * Correos de la etiqueta de alertas desde hace $sinceDays días. Solo lectura: no los marca ni los borra.
     *
     * @return iterable<RawEmail>
     */
    public function fetch(int $sinceDays): iterable;
}
