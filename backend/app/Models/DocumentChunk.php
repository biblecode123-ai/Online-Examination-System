<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentChunk extends Model
{
    protected $fillable = [
        'document_id', 'chunk_number', 'start_page', 'end_page', 'text',
        'status', 'questions_generated', 'processing_time', 'ai_response',
        'error', 'retry_count',
    ];

    protected $casts = [
        'ai_response' => 'array',
        'processing_time' => 'float',
        'chunk_number' => 'integer',
        'start_page' => 'integer',
        'end_page' => 'integer',
        'questions_generated' => 'integer',
        'retry_count' => 'integer',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(SourceDocument::class, 'document_id');
    }

    public function getExtractedQuestionsAttribute(): array
    {
        return $this->ai_response['questions'] ?? [];
    }
}
