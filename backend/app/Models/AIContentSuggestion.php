<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AIContentSuggestion extends Model
{
    use HasFactory;

    protected $table = 'ai_content_suggestions';

    protected $fillable = [
        'question_id',
        'type',
        'old_value',
        'suggested_value',
        'confidence_score',
        'status',
        'generated_by',
        'rejection_reason',
    ];

    protected $casts = [
        'suggested_value' => 'array',
        'confidence_score' => 'decimal:2',
    ];

    public function question()
    {
        return $this->belongsTo(Question::class);
    }

    public function approve(): void
    {
        $this->update(['status' => 'approved']);
    }

    public function reject(?string $reason = null): void
    {
        $this->update([
            'status' => 'rejected',
            'rejection_reason' => $reason,
        ]);
    }
}
