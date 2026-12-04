<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A single question extracted from an uploaded document, awaiting admin review.
 *
 * Lifecycle: pending → (valid | needs_review | invalid) → approved/rejected → imported/skipped/failed.
 * Seeding into the question bank happens ONLY from approved items.
 */
class QuestionImportItem extends Model
{
    protected $fillable = [
        'document_id',
        'chunk_id',
        'source_page',
        'source_question_number',
        'raw_text',
        'question_text',
        'options',
        'answer_source',
        'explanation',
        'explanation_source',
        'question_type',
        'difficulty',
        'bloom_level',
        'course_id',
        'chapter_id',
        'topic_id',
        'sub_topic_id',
        'mapping_status',
        'validation_status',
        'validation_errors',
        'duplicate_status',
        'duplicate_of_question_id',
        'review_status',
        'import_status',
        'imported_question_id',
        'error_message',
    ];

    protected $casts = [
        'options' => 'array',
        'validation_errors' => 'array',
        'source_page' => 'integer',
        'source_question_number' => 'integer',
    ];

    public function document(): BelongsTo
    {
        return $this->belongsTo(SourceDocument::class, 'document_id');
    }

    public function chunk(): BelongsTo
    {
        return $this->belongsTo(DocumentChunk::class, 'chunk_id');
    }

    public function importedQuestion(): BelongsTo
    {
        return $this->belongsTo(Question::class, 'imported_question_id');
    }

    public function scopeForDocument($query, int $documentId)
    {
        return $query->where('document_id', $documentId);
    }
}
