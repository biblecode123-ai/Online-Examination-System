<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SourceDocument extends Model
{
    protected $fillable = [
        'filename', 'original_name', 'mime_type', 'size', 'storage_path',
        'uploaded_by', 'status', 'processing_started_at', 'processing_finished_at',
        'processing_time', 'total_pages', 'total_chunks', 'questions_found',
        'questions_imported', 'questions_skipped', 'duplicates_found', 'errors_count',
        'errors', 'ai_provider', 'ai_model', 'import_mode', 'language', 'settings',
    ];

    protected $casts = [
        'processing_started_at' => 'datetime',
        'processing_finished_at' => 'datetime',
        'settings' => 'array',
        'errors' => 'array',
        'total_pages' => 'integer',
        'total_chunks' => 'integer',
        'questions_found' => 'integer',
        'questions_imported' => 'integer',
        'questions_skipped' => 'integer',
        'duplicates_found' => 'integer',
        'errors_count' => 'integer',
    ];

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class, 'document_id');
    }

    public function isProcessed(): bool
    {
        return in_array($this->status, ['processed', 'imported']);
    }

    public function getProgressAttribute(): int
    {
        if ($this->total_chunks === 0) return 0;
        $completed = $this->chunks()->whereIn('status', ['completed', 'failed'])->count();
        return (int) round(($completed / $this->total_chunks) * 100);
    }

    public function getSizeFormattedAttribute(): string
    {
        $bytes = $this->size;
        if ($bytes >= 1048576) return round($bytes / 1048576, 2) . ' MB';
        if ($bytes >= 1024) return round($bytes / 1024, 2) . ' KB';
        return $bytes . ' B';
    }
}
