<?php

namespace App\Services\Import;

final class ImportResult
{
    public int $fetched = 0;

    public int $created = 0;

    public int $updated = 0;

    public int $discarded = 0;

    public int $removed = 0;

    public ?string $error = null;

    /** @var array<string, int> motivo => cantidad */
    public array $discardReasons = [];

    public function ok(): bool
    {
        return $this->error === null;
    }
}
