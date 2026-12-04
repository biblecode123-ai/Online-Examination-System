<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\QuestionVisualization
 *
 * @property int $id
 * @property int $question_id
 * @property string|null $concept
 * @property string|null $learning_objective
 * @property string|null $visualization_type
 * @property array|null $visualization_json
 * @property string|null $image_prompt
 * @property string|null $image_url
 * @property string $status
 * @property string|null $ai_provider
 * @property string|null $ai_model
 * @property int $generation_version
 * @property string|null $error_message
 * @property float|null $confidence
 * @property array|null $student_focus
 * @property array|null $keywords
 * @property int|null $generation_time_ms
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \App\Models\Question $question
 *
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionVisualization newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionVisualization newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionVisualization query()
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionVisualization whereQuestionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionVisualization whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|QuestionVisualization whereVisualizationType($value)
 *
 * @mixin \Eloquent
 */
class QuestionVisualization extends Model
{
    use HasFactory;

    protected $fillable = [
        'question_id',
        'concept',
        'learning_objective',
        'visualization_type',
        'visualization_json',
        'image_prompt',
        'image_url',
        'status',
        'ai_provider',
        'ai_model',
        'generation_version',
        'error_message',
        'confidence',
        'student_focus',
        'keywords',
        'generation_time_ms',
    ];

    protected $casts = [
        'visualization_json' => 'array',
        'student_focus' => 'array',
        'keywords' => 'array',
        'confidence' => 'float',
        'generation_time_ms' => 'integer',
        'generation_version' => 'integer',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class);
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeProcessing($query)
    {
        return $query->where('status', 'processing');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }
}
