<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentLearningProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'course_id',
        'subject_name',
        'mastery_percentage',
        'confidence_score',
        'total_questions_attempted',
        'total_correct',
        'total_study_time_minutes',
        'total_quizzes_taken',
        'average_quiz_score',
        'average_difficulty_handled',
        'weak_subtopics',
        'strong_subtopics',
        'learning_patterns',
        'proficiency_level',
        'last_activity_at',
        'snapshot_at',
    ];

    protected $casts = [
        'mastery_percentage' => 'decimal:2',
        'confidence_score' => 'decimal:2',
        'average_quiz_score' => 'decimal:2',
        'average_difficulty_handled' => 'decimal:2',
        'weak_subtopics' => 'array',
        'strong_subtopics' => 'array',
        'learning_patterns' => 'array',
        'last_activity_at' => 'datetime',
        'snapshot_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /**
     * Get proficiency level based on mastery percentage.
     */
    public static function getProficiencyLevel(float $mastery): string
    {
        if ($mastery >= 90) return 'expert';
        if ($mastery >= 75) return 'advanced';
        if ($mastery >= 50) return 'intermediate';
        if ($mastery >= 25) return 'beginner';
        return 'novice';
    }
}
