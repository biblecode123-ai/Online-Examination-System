<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Explicit membership of a student in a League. Only active members earn
 * League points from quizzes tagged with that League, and only their scores
 * appear on that League's leaderboard.
 */
class LeagueMembership extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'league_id',
        'is_active',
        'joined_at',
        'total_xp_earned',
        'quizzes_completed',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'joined_at' => 'datetime',
        'total_xp_earned' => 'integer',
        'quizzes_completed' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }
}
