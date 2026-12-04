<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentQuestionAnalytics extends Model
{
    use HasFactory;

    protected $table = 'student_question_analytics';

    protected $fillable = [
        'student_id',
        'question_id',
        'exam_attempt_id',
        'selected_option',
        'correct_answer',
        'is_correct',
        'time_taken',
        'used_hint',
        'used_ai',
        'bookmarked',
        'attempted_at',
    ];

    protected $casts = [
        'is_correct' => 'boolean',
        'time_taken' => 'integer',
        'used_hint' => 'boolean',
        'used_ai' => 'boolean',
        'bookmarked' => 'boolean',
        'attempted_at' => 'datetime',
    ];

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function question()
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    public function attempt()
    {
        return $this->belongsTo(ExamAttempt::class, 'exam_attempt_id');
    }
}
