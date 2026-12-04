<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdaptiveLearningSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'question_id',
        'study_plan_task_id',
        'concept',
        'ai_explanation',
        'simple_explanation',
        'real_life_example',
        'memory_trick',
        'attempt_number',
        'previous_accuracy',
        'new_accuracy',
        'difficulty_level',
        'is_mastered',
        'retry_questions',
        'performance_history',
        'explained_at',
        'retry_at',
    ];

    protected $casts = [
        'previous_accuracy' => 'decimal:2',
        'new_accuracy' => 'decimal:2',
        'is_mastered' => 'boolean',
        'retry_questions' => 'array',
        'performance_history' => 'array',
        'explained_at' => 'datetime',
        'retry_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(StudyPlanTask::class, 'study_plan_task_id');
    }
}
