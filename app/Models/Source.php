<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Source extends Model
{
    protected $fillable = ['key', 'name', 'method', 'group', 'active', 'last_run_at', 'last_success_at', 'last_error'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'last_run_at' => 'datetime', 'last_success_at' => 'datetime'];
    }

    public function vacancies(): HasMany
    {
        return $this->hasMany(Vacancy::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(AgentRun::class);
    }
}
