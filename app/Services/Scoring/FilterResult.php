<?php

namespace App\Services\Scoring;

final class FilterResult
{
    /** @param  array<string, string>  $reasons  código del filtro => motivo legible */
    public function __construct(public readonly array $reasons = []) {}

    public function passed(): bool
    {
        return $this->reasons === [];
    }

    public function reasonText(): ?string
    {
        return $this->passed() ? null : implode(' ', $this->reasons);
    }
}
