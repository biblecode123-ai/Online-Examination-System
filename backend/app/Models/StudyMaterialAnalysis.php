<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyMaterialAnalysis extends Model
{
    use HasFactory;

    protected $fillable = [
        'study_material_id',
        'user_id',
        'summary',
        'concepts',
        'learning_objectives',
        'flashcards',
        'key_terms',
        'metadata',
    ];

    protected $casts = [
        'concepts' => 'array',
        'learning_objectives' => 'array',
        'flashcards' => 'array',
        'key_terms' => 'array',
        'metadata' => 'array',
    ];

    public function studyMaterial(): BelongsTo
    {
        return $this->belongsTo(StudyMaterial::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
