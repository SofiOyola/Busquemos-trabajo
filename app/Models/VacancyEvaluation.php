<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VacancyEvaluation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'benefits' => 'array',
            'requirements_met' => 'array',
            'requirements_missing' => 'array',
            'alerts' => 'array',
            'complete' => 'boolean',
            'salary_assumed' => 'boolean',
            'is_current' => 'boolean',
            'points_a' => 'float', 'points_b' => 'float', 'points_c' => 'float',
            'points_d' => 'float', 'points_e' => 'float', 'points_f' => 'float',
            'total' => 'float', 'max_possible' => 'float',
            'grade_role' => 'integer', 'grade_level' => 'integer', 'grade_growth' => 'integer',
            'years_experience_required' => 'integer',
        ];
    }

    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }
}
