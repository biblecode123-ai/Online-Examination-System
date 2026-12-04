<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudyPlan extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'purpose',
        'department_id',
        'stream',
        'exam_date',
        'status',
    ];

    protected $casts = [
        'exam_date' => 'date',
        'purpose' => 'string', // Will be validated as enum
        'status' => 'string', // Will be validated as enum
    ];

    /**
     * Get the allowed purpose values.
     */
    public static function getPurposeValues(): array
    {
        return ['exit_exam', 'entrance_exam', 'mid_exam', 'final_exam', 'other'];
    }

    /**
     * Get the allowed status values.
     */
    public static function getStatusValues(): array
    {
        return ['active', 'completed', 'cancelled', 'paused'];
    }

    /**
     * Boot the model to add validation.
     */
    protected static function booted()
    {
        static::saving(function ($studyPlan) {
            // Validate purpose enum
            if ($studyPlan->purpose && !in_array($studyPlan->purpose, self::getPurposeValues())) {
                throw new \InvalidArgumentException("Invalid purpose value. Allowed values: " . implode(', ', self::getPurposeValues()));
            }

            // Validate status enum
            if ($studyPlan->status && !in_array($studyPlan->status, self::getStatusValues())) {
                throw new \InvalidArgumentException("Invalid status value. Allowed values: " . implode(', ', self::getStatusValues()));
            }
        });
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(StudyPlanTarget::class);
    }

    public function availabilities(): HasMany
    {
        return $this->hasMany(StudyPlanAvailability::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(StudyPlanTask::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(StudyPlanNotification::class);
    }
}
