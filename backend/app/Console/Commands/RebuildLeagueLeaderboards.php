<?php

namespace App\Console\Commands;

use App\Models\League;
use App\Models\LeagueLeaderboard;
use App\Models\XpAward;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Rebuilds every League leaderboard from the XP ledger (xp_awards) and
 * recalculates ranks. This is a safety net — the real-time finalization
 * pipeline already upserts rows — and mirrors the proven snapshot pattern.
 */
class RebuildLeagueLeaderboards extends Command
{
    protected $signature = 'quiz:leaderboards';

    protected $description = 'Rebuild league leaderboards from the XP ledger (xp_awards) and recalculate ranks.';

    public function handle(): int
    {
        $periods = [
            LeagueLeaderboard::PERIOD_DAILY => [now()->startOfDay(), now()->endOfDay()],
            LeagueLeaderboard::PERIOD_WEEKLY => [now()->startOfWeek(), now()->endOfWeek()],
            LeagueLeaderboard::PERIOD_MONTHLY => [now()->startOfMonth(), now()->endOfMonth()],
            LeagueLeaderboard::PERIOD_ALL_TIME => [Carbon::parse('2000-01-01'), now()->addYears(5)],
        ];

        $leagues = League::where('is_active', true)->get();

        foreach ($leagues as $league) {
            foreach ($periods as $periodType => [$start, $end]) {
                LeagueLeaderboard::where('league_id', $league->id)
                    ->where('period_type', $periodType)
                    ->whereDate('period_start', $start->toDateString())
                    ->delete();

                $aggregates = XpAward::where('league_id', $league->id)
                    ->when($periodType !== LeagueLeaderboard::PERIOD_ALL_TIME, fn ($q) => $q->whereBetween('created_at', [$start, $end]))
                    ->selectRaw('user_id, SUM(xp_amount) as total_xp, COUNT(DISTINCT exam_id) as quizzes_completed')
                    ->groupBy('user_id')
                    ->get();

                foreach ($aggregates as $row) {
                    // insertOrIgnore guards against a real-time finalize
                    // upserting the same row between our delete and re-insert.
                    LeagueLeaderboard::insertOrIgnore([
                        'league_id' => $league->id,
                        'user_id' => $row->user_id,
                        'period_type' => $periodType,
                        'period_start' => $start->toDateString(),
                        'period_end' => $end->toDateString(),
                        'total_xp' => (int) $row->total_xp,
                        'quizzes_completed' => (int) $row->quizzes_completed,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }

                LeagueLeaderboard::recalculateRanks($league->id, $periodType, $start->toDateString());
            }
        }

        $this->info('League leaderboards rebuilt from the XP ledger.');

        return self::SUCCESS;
    }
}
