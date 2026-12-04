<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\AIQuestionExplanation
 *
 * @property int $id
 * @property int $question_id
 * @property string $student_answer
 * @property string $ai_explanation
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Question $question
 */
class AIQuestionExplanation extends Model
{
    use HasFactory;

    protected $table = 'ai_question_explanations';

    protected $fillable = [
        'question_id',
        'student_answer',
        'ai_explanation',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class, 'question_id');
    }
}
