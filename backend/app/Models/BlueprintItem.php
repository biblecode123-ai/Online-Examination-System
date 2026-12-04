<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlueprintItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'blueprint_id',
        'course_id',
        'chapter_id',
        'question_count',
        'learning_domain',
        'weight_percentage',
        'notes',
    ];

    protected $casts = [
        'question_count' => 'integer',
        'learning_domain' => 'string',
        'weight_percentage' => 'float',
    ];

    public function blueprint(): BelongsTo
    {
        return $this->belongsTo(Blueprint::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function chapter(): BelongsTo
    {
        return $this->belongsTo(Chapter::class);
    }
}
