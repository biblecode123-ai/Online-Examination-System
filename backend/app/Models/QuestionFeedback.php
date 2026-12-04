<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuestionFeedback extends Model
{
    protected $table = 'question_feedback';

    protected $fillable = [
        'user_id',
        'question_id',
        'exam_attempt_id',
        'feedback_type',
        'comment',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function question()
    {
        return $this->belongsTo(Question::class);
    }

    public function examAttempt()
    {
        return $this->belongsTo(ExamAttempt::class);
    }
}
