<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vacancy extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'country_restriction' => 'array',
            'benefits' => 'array',
            'tags' => 'array',
            'alerts' => 'array',
            'partial' => 'boolean',
            'passed_filters' => 'boolean',
            'salary_min' => 'float',
            'salary_max' => 'float',
            'salary_cop_month' => 'float',
            'published_at' => 'datetime',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function links(): HasMany
    {
        return $this->hasMany(VacancyLink::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(VacancyEvaluation::class);
    }

    public function evaluation(): HasOne
    {
        return $this->hasOne(VacancyEvaluation::class)->where('is_current', true);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('passed_filters', true)->whereNull('removed_at');
    }

    public function scopeDiscarded(Builder $q): Builder
    {
        return $q->where('passed_filters', false);
    }
}
