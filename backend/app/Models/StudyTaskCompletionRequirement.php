<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyTaskCompletionRequirement extends Model
{
    use HasFactory;

    protected $fillable = [
        'study_plan_task_id',
        'requirement_type',
        'requirement_value',
        'is_completed',
        'completed_at',
        'metadata',
    ];

    protected $casts = [
        'is_completed' => 'boolean',
        'completed_at' => 'datetime',
        'metadata' => 'array',
    ];

    /**
     * Get the allowed requirement type values.
     */
    public static function getRequirementTypeValues(): array
    {
        return [
            'read_notes',
            'open_material',
            'minimum_time',
            'complete_questions',
            'complete_quiz',
            'view_video',
            'review_materials'
        ];
    }

    /**
     * Boot the model to add validation.
     */
    protected static function booted()
    {
        static::saving(function ($requirement) {
            // Validate requirement_type enum
            if ($requirement->requirement_type && !in_array($requirement->requirement_type, self::getRequirementTypeValues())) {
                throw new \InvalidArgumentException("Invalid requirement_type value. Allowed values: " . implode(', ', self::getRequirementTypeValues()));
            }

            // Auto-set completed_at when status changes to completed
            if ($requirement->isDirty('is_completed') && $requirement->is_completed && !$requirement->completed_at) {
                $requirement->completed_at = now();
            }
        });
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(StudyPlanTask::class, 'study_plan_task_id');
    }
}
