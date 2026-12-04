<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\QuestionImage
 *
 * @property int $id
 * @property int $question_id
 * @property string $image_url
 * @property \Illuminate\Support\Carbon $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Question $question
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionImage newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionImage newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionImage query()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionImage whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionImage whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionImage whereImageUrl($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionImage whereQuestionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionImage whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class QuestionImage extends Model
{
    use HasFactory;

    protected $fillable = [
        'question_id',
        'image_url',
    ];

    protected $casts = [
        'image_url' => 'string',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
