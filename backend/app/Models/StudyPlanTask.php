<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyPlanTask extends Model
{
    use HasFactory;

    protected $fillable = [
        'study_plan_id',
        'study_plan_target_id',
        'title',
        'description',
        'scheduled_date',
        'start_time',
        'end_time',
        'status',
        'sort_order',
        'completed_at',
        'planned_minutes',
    ];

    protected $casts = [
        'scheduled_date' => 'date',
        'sort_order' => 'integer',
        'completed_at' => 'datetime',
        'planned_minutes' => 'integer',
    ];

    /**
     * Get the allowed status values.
     */
    public static function getStatusValues(): array
    {
        return ['pending', 'in_progress', 'completed', 'skipped', 'missed'];
    }

    /**
     * Boot the model to add validation.
     */
    protected static function booted()
    {
        static::saving(function ($task) {
            // Validate status enum
            if ($task->status && !in_array($task->status, self::getStatusValues())) {
                throw new \InvalidArgumentException("Invalid status value. Allowed values: " . implode(', ', self::getStatusValues()));
            }

            // Auto-set completed_at when status changes to completed
            if ($task->isDirty('status') && $task->status === 'completed' && !$task->completed_at) {
                $task->completed_at = now();
            }
        });
    }

    public function studyPlan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class);
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(StudyPlanTarget::class, 'study_plan_target_id');
    }

    public function notifications()
    {
        return $this->hasMany(StudyPlanNotification::class);
    }

    public function studySessions()
    {
        return $this->hasMany(StudySession::class, 'study_plan_task_id');
    }

    public function completionRequirements()
    {
        return $this->hasMany(StudyTaskCompletionRequirement::class, 'study_plan_task_id');
    }
}
