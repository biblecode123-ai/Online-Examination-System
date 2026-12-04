<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class LeaderboardSnapshot extends Model
{
    use HasFactory;

    protected $fillable = [
        'period',
        'user_id',
        'points',
        'rank',
        'referral_count',
        'activity_score',
        'period_start',
        'period_end',
    ];

    protected $casts = [
        'points' => 'integer',
        'rank' => 'integer',
        'referral_count' => 'integer',
        'activity_score' => 'integer',
        'period_start' => 'datetime',
        'period_end' => 'datetime',
    ];

    /**
     * Get the user that owns the snapshot.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope to get snapshots by period.
     */
    public function scopeByPeriod($query, $period)
    {
        return $query->where('period', $period);
    }

    /**
     * Scope to get current snapshots.
     */
    public function scopeCurrent($query)
    {
        return $query->where('period_start', '<=', now())
            ->where('period_end', '>', now());
    }

    /**
     * Scope to get snapshots ordered by rank.
     */
    public function scopeOrderedByRank($query)
    {
        return $query->orderBy('rank');
    }

    /**
     * Scope to get snapshots ordered by points.
     */
    public function scopeOrderedByPoints($query)
    {
        return $query->orderByDesc('points');
    }

    /**
     * Calculate total score (points + activity score).
     */
    public function getTotalScoreAttribute(): int
    {
        return $this->points + $this->activity_score;
    }
}
