<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-league, per-period XP leaderboard row.
 *
 * Rows are upserted on every qualifying quiz finalization and rebuilt from
 * the XP ledger (xp_awards) by the `quiz:leaderboards` command. Every League
 * has its OWN leaderboard — leagues are never merged.
 */
class LeagueLeaderboard extends Model
{
    use HasFactory;

    public const PERIOD_DAILY = 'daily';
    public const PERIOD_WEEKLY = 'weekly';
    public const PERIOD_MONTHLY = 'monthly';
    public const PERIOD_ALL_TIME = 'all_time';

    public const PERIODS = [
        self::PERIOD_DAILY,
        self::PERIOD_WEEKLY,
        self::PERIOD_MONTHLY,
        self::PERIOD_ALL_TIME,
    ];

    protected $fillable = [
        'league_id',
        'user_id',
        'period_type',
        'period_start',
        'period_end',
        'total_xp',
        'quizzes_completed',
        'rank',
    ];

    protected $casts = [
        'total_xp' => 'integer',
        'quizzes_completed' => 'integer',
        'rank' => 'integer',
        'period_start' => 'date',
        'period_end' => 'date',
    ];

    public function league(): BelongsTo
    {
        return $this->belongsTo(League::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Recalculate dense ranks (ties share a rank) for one league × period
     * window. The unique index (league_id, user_id, period_type, period_start)
     * guarantees a single row per student per window.
     */
    public static function recalculateRanks(int $leagueId, string $periodType, string $periodStart): void
    {
        $rows = static::where('league_id', $leagueId)
            ->where('period_type', $periodType)
            ->whereDate('period_start', $periodStart)
            ->orderByDesc('total_xp')
            ->get();

        $position = 0;
        $lastXp = null;
        $rank = 0;

        foreach ($rows as $row) {
            $position++;
            if ($lastXp === null || $row->total_xp < $lastXp) {
                $rank = $position;
            }
            $lastXp = $row->total_xp;

            if ((int) $row->rank !== $rank) {
                $row->update(['rank' => $rank]);
            }
        }
    }
}
