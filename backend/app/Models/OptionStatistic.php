<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\OptionStatistic
 *
 * @property int $id
 * @property int $question_id
 * @property int $option_id
 * @property int $selected_count
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\QuestionOption $option
 * @property-read \App\Models\Question $question
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic query()
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic whereOptionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic whereQuestionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic whereSelectedCount($value)
 * @method static \Illuminate\Database\Eloquent\Builder|OptionStatistic whereUpdatedAt($value)
 * @mixin \Eloquent
 */
class OptionStatistic extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'question_id',
        'option_id',
        'selected_count',
    ];

    protected $casts = [
        'selected_count' => 'integer',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class, 'question_id');
    }

    public function option()
    {
        return $this->belongsTo(QuestionOption::class, 'option_id');
    }

    /**
     * Increment the selection count for this option.
     *
     * @return void
     */
    public function recordSelection()
    {
        $this->selected_count += 1;
        $this->save();
    }
}
