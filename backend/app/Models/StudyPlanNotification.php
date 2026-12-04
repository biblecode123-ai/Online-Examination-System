<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudyPlanNotification extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'study_plan_id',
        'study_plan_task_id',
        'type',
        'title',
        'message',
        'is_read',
        'data',
        'scheduled_date',
        'scheduled_time',
    ];

    protected $casts = [
        'is_read' => 'boolean',
        'data' => 'array',
        'scheduled_date' => 'date',
    ];

    /**
     * Get the allowed notification type values.
     */
    public static function getTypeValues(): array
    {
        return ['reminder', 'missed', 'reschedule', 'suggestion'];
    }

    /**
     * Boot the model to add validation.
     */
    protected static function booted()
    {
        static::saving(function ($notification) {
            // Validate type enum
            if ($notification->type && !in_array($notification->type, self::getTypeValues())) {
                throw new \InvalidArgumentException("Invalid type value. Allowed values: " . implode(', ', self::getTypeValues()));
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function studyPlan()
    {
        return $this->belongsTo(StudyPlan::class);
    }

    public function studyPlanTask()
    {
        return $this->belongsTo(StudyPlanTask::class);
    }
}
