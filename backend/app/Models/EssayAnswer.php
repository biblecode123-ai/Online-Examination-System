<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\EssayAnswer
 *
 * @property int $id
 * @property int $question_id
 * @property string $reference_answer
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Question $question
 * @method static \Illuminate\Database\Eloquent\Builder|EssayAnswer newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|EssayAnswer newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|EssayAnswer query()
 * @method static \Illuminate\Database\Eloquent\Builder|EssayAnswer whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|EssayAnswer whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|EssayAnswer whereQuestionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|EssayAnswer whereReferenceAnswer($value)
 * @method static \Illuminate\Database\Eloquent\Builder|EssayAnswer whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class EssayAnswer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'question_id',
        'reference_answer',
    ];

    protected $casts = [
        'reference_answer' => 'string',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
