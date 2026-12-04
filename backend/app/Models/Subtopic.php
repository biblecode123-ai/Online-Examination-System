<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubTopic extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'sub_topics';

    protected $fillable = [
        'topic_id',
        'name',
        'title',
        'order_index',
        'sort_order',
        'description',
        'content',
        'is_active',
        'has_visualization',
        'visualization_type',
        'visualization_config',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'has_visualization' => 'boolean',
        'order_index' => 'integer',
        'sort_order' => 'integer',
        'visualization_config' => 'array',
    ];

    public function topic(): BelongsTo
    {
        return $this->belongsTo(Topic::class);
    }

    public function studyMaterials(): HasMany
    {
        return $this->hasMany(StudyMaterial::class, 'sub_topic_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(Question::class, 'sub_topic_id');
    }
}
