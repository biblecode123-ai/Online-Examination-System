<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\ExamQuestion
 *
 * @property int $id
 * @property int $exam_id
 * @property int $question_id
 * @property int|null $order_number
 * @property int $points
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Exam $exam
 * @property-read \App\Models\Question $question
 * @method static \Illuminate\Database\Eloquent\Builder|ExamQuestion newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamQuestion newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamQuestion query()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamQuestion whereExamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamQuestion whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamQuestion whereOrderNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamQuestion wherePoints($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamQuestion whereQuestionId($value)
 * @mixin \Eloquent
 */
class ExamQuestion extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'exam_id',
        'question_id',
        'order_number',
        'points',
    ];

    protected $casts = [
        'order_number' => 'integer',
        'points' => 'integer',
    ];

    // Default points value
    protected $attributes = [
        'points' => 1,
    ];

    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function question()
    {
        return $this->belongsTo(Question::class, 'question_id');
    }
}
