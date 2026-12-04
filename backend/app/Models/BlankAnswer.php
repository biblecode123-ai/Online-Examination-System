<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\BlankAnswer
 *
 * @property int $id
 * @property int $question_id
 * @property string $correct_answer
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Question $question
 * @method static \Illuminate\Database\Eloquent\Builder|BlankAnswer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BlankAnswer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|BlankAnswer query()
 * @method static \Illuminate\Database\Eloquent\Builder|BlankAnswer whereCorrectAnswer($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BlankAnswer whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BlankAnswer whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BlankAnswer whereQuestionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|BlankAnswer whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class BlankAnswer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'question_id',
        'correct_answer',
    ];

    protected $casts = [
        'correct_answer' => 'string',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
