<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentMasteryProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'course_id',
        'topic_id',
        'overall_mastery',
        'quiz_mastery',
        'consistency_mastery',
        'accuracy_mastery',
        'improvement_mastery',
        'total_quizzes_taken',
        'total_questions_answered',
        'total_correct_answers',
        'total_wrong_answers',
        'consecutive_days_studied',
        'longest_streak',
        'average_quiz_score',
        'previous_mastery',
        'weak_areas',
        'strong_areas',
        'recommendations',
        'calculated_at',
    ];

    protected $casts = [
        'overall_mastery' => 'decimal:2',
        'quiz_mastery' => 'decimal:2',
        'consistency_mastery' => 'decimal:2',
        'accuracy_mastery' => 'decimal:2',
        'improvement_mastery' => 'decimal:2',
        'average_quiz_score' => 'decimal:2',
        'previous_mastery' => 'decimal:2',
        'weak_areas' => 'array',
        'strong_areas' => 'array',
        'recommendations' => 'array',
        'calculated_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }
}
