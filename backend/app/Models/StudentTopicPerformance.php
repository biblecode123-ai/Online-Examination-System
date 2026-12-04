<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class StudentTopicPerformance extends Model
{
    use HasFactory;

    protected $table = 'student_topic_performance';

    protected $fillable = [
        'student_id',
        'topic_id',
        'total_questions',
        'correct_answers',
        'wrong_answers',
        'mastery_score',
    ];

    protected $casts = [
        'mastery_score' => 'decimal:2',
    ];

    public function student()
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function topic()
    {
        return $this->belongsTo(Topic::class, 'topic_id');
    }
}
