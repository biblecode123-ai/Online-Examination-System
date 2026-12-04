<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlueprintOutcome extends Model
{
    use HasFactory;

    protected $fillable = [
        'blueprint_course_id',
        'chapter_id',
        'topic_id',
        'subtopic_id',
        'objective_statement',
        'outcome_share_percentage',
    ];

    protected function casts(): array
    {
        return [
            'outcome_share_percentage' => 'decimal:2',
        ];
    }

    public function blueprintCourse(): BelongsTo
    {
        return $this->belongsTo(BlueprintCourse::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function subtopic(): BelongsTo
    {
        return $this->belongsTo(SubTopic::class);
    }
}
