<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * App\Models\AudienceAssignment
 *
 * Polymorphic pivot linking a specific student to audience=specific content.
 * Works for any content type (exams, study materials, and future types).
 */
class AudienceAssignment extends Model
{
    protected $fillable = [
        'audienceable_type',
        'audienceable_id',
        'user_id',
    ];

    public function audienceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
