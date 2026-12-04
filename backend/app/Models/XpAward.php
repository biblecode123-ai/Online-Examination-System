<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * XP ledger entry — every XP award has a source and an idempotency key.
 *
 * Sources:
 *  - QUESTION_CORRECT  (amount = the question's point value, from the DB)
 *  - STREAK_MILESTONE  (amount = the milestone's reward_xp)
 *
 * The unique idempotency_key prevents duplicate awards (double submission,
 * replay, scheduler racing the student's own submit).
 */
class XpAward extends Model
{
    use HasFactory;

    public const SOURCE_QUESTION_CORRECT = 'QUESTION_CORRECT';
    public const SOURCE_STREAK_MILESTONE = 'STREAK_MILESTONE';

    protected $fillable = [
        'user_id',
        'source_type',
        'source_id',
        'xp_amount',
        'description',
        'exam_id',
        'league_id',
        'idempotency_key',
    ];

    protected $casts = [
        'xp_amount' => 'integer',
        'source_id' => 'integer',
        'exam_id' => 'integer',
        'league_id' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function exam(): BelongsTo
    {
        return $this->belongsTo(Exam::class);
    }

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }
}
