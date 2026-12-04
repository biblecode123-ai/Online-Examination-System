<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\MatchingPair
 *
 * @property int $id
 * @property int $question_id
 * @property string $left_item
 * @property string $right_item
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Question $question
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair query()
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair whereLeftItem($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair whereQuestionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair whereRightItem($value)
 * @method static \Illuminate\Database\Eloquent\Builder|MatchingPair whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class MatchingPair extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'question_id',
        'left_item',
        'right_item',
    ];

    protected $casts = [
        'left_item' => 'string',
        'right_item' => 'string',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class);
    }
}
