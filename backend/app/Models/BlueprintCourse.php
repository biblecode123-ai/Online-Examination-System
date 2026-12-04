<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BlueprintCourse extends Model
{
    use HasFactory;

    protected $fillable = [
        'blueprint_theme_id',
        'course_id',
        'weight_percentage',
        'general_objective',
        'specific_objectives',
    ];

    protected function casts(): array
    {
        return [
            'weight_percentage' => 'decimal:2',
            'specific_objectives' => 'array',
        ];
    }

    /**
     * Credit hours are derived from the related Course, not stored here.
     */
    public function getCreditHoursAttribute(): int
    {
        return $this->course?->credit_hours ?? 0;
    }

    public function theme(): BelongsTo
    {
        return $this->belongsTo(BlueprintTheme::class, 'blueprint_theme_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function itemDistribution(): HasOne
    {
        return $this->hasOne(BlueprintItemDistribution::class);
    }

    public function outcomes(): HasMany
    {
        return $this->hasMany(BlueprintOutcome::class);
    }
}
