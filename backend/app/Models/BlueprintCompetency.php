<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class BlueprintCompetency extends Model
{
    use HasFactory;

    protected $fillable = [
        'blueprint_area_id',
        'chapter_id',
        'topic_id',
        'sub_topic_id',
        'name',
        'description',
        'question_count',
        'learning_domain',
        'order_index',
    ];

    protected function casts(): array
    {
        return [
            'order_index' => 'integer',
            'question_count' => 'integer',
        ];
    }

    public function blueprintArea(): BelongsTo
    {
        return $this->belongsTo(BlueprintArea::class);
    }

    /** Registered curriculum references (null = legacy text-only row). */
    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function subTopic(): BelongsTo
    {
        return $this->belongsTo(SubTopic::class, 'sub_topic_id');
    }

    public function questions(): BelongsToMany
    {
        return $this->belongsToMany(Question::class, 'blueprint_question', 'competency_id', 'question_id')
            ->withPivot(['blueprint_area_id', 'weight'])
            ->withTimestamps();
    }
}
