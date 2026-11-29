<?php

namespace App\Models;

use App\Data\VacancyData;
use Carbon\CarbonImmutable;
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
            'salary_period_inferred' => 'boolean',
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
        return $q->where('passed_filters', true)->whereNull('removed_at')->whereNull('duplicate_of_id');
    }

    public function original(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class, 'duplicate_of_id');
    }

    /** Texto que se envía a la IA: solo datos de la vacante, nunca datos personales. */
    public function textForAi(): string
    {
        return trim(implode("\n", array_filter([
            'Cargo: '.$this->title,
            $this->company ? 'Empresa: '.$this->company : null,
            $this->location ? 'Ubicación: '.$this->location : null,
            $this->salary_text ? 'Salario publicado: '.$this->salary_text : null,
            $this->job_type ? 'Tipo: '.$this->job_type : null,
            $this->description ? "Descripción:\n".$this->description : 'Descripción: no disponible.',
        ])));
    }

    /** @param  list<string>  $extraBenefits */
    public function toData(array $extraBenefits = []): VacancyData
    {
        return new VacancyData(
            source: $this->source?->key ?? 'desconocida',
            sourceMethod: $this->source_method,
            externalId: $this->external_id,
            title: $this->title,
            company: $this->company,
            url: $this->url,
            location: $this->location,
            workMode: $this->work_mode,
            countryRestriction: $this->country_restriction ?? [],
            salaryMin: $this->salary_min,
            salaryMax: $this->salary_max,
            currency: $this->currency,
            salaryPeriod: $this->salary_period,
            salaryText: $this->salary_text,
            jobType: $this->job_type,
            seniority: $this->seniority,
            publishedAt: $this->published_at ? CarbonImmutable::instance($this->published_at) : null,
            description: $this->description,
            benefits: array_values(array_unique(array_merge($this->benefits ?? [], $extraBenefits))),
            tags: $this->tags ?? [],
            partial: $this->partial,
            salaryPeriodInferred: $this->salary_period_inferred,
        );
    }

    public function scopeDiscarded(Builder $q): Builder
    {
        return $q->where('passed_filters', false);
    }
}
