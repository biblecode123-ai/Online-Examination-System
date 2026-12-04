<?php

namespace App\Services;

use App\Models\LeaderboardSnapshot;
use App\Models\User;
use App\Models\PointsLedger;
use App\Models\UserActivitySession;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LeaderboardService
{
    protected PointService $pointService;

    public function __construct(PointService $pointService)
    {
        $this->pointService = $pointService;
    }

    /**
     * Generate leaderboard snapshot for a period.
     */
    public function generateSnapshot(string $period): void
    {
        $periodDates = $this->getPeriodDates($period);

        // Calculate user scores
        $userScores = $this->calculateUserScores($periodDates['start'], $periodDates['end']);

        // Rank users
        $rankedUsers = $this->rankUsers($userScores);

        // Store snapshots
        foreach ($rankedUsers as $ranked) {
            LeaderboardSnapshot::updateOrCreate(
                [
                    'period' => $period,
                    'user_id' => $ranked['user_id'],
                    'period_start' => $periodDates['start'],
                ],
                [
                    'points' => $ranked['points'],
                    'rank' => $ranked['rank'],
                    'referral_count' => $ranked['referral_count'],
                    'activity_score' => $ranked['activity_score'],
                    'period_end' => $periodDates['end'],
                ]
            );
        }

        // Clear cache
        Cache::forget("leaderboard:{$period}");
    }

    /**
     * Get period start and end dates.
     */
    protected function getPeriodDates(string $period): array
    {
        return match($period) {
            'daily' => [
                'start' => now()->startOfDay(),
                'end' => now()->endOfDay(),
            ],
            'weekly' => [
                'start' => now()->startOfWeek(),
                'end' => now()->endOfWeek(),
            ],
            'monthly' => [
                'start' => now()->startOfMonth(),
                'end' => now()->endOfMonth(),
            ],
            'all_time' => [
                'start' => now()->subYears(10), // Effectively all time
                'end' => now(),
            ],
            default => [
                'start' => now()->startOfDay(),
                'end' => now()->endOfDay(),
            ],
        };
    }

    /**
     * Calculate user scores for a period.
     */
    protected function calculateUserScores($startDate, $endDate): array
    {
        // Get points earned in period
        $pointsData = PointsLedger::whereBetween('created_at', [$startDate, $endDate])
            ->select('user_id', DB::raw('SUM(points) as total_points'))
            ->groupBy('user_id')
            ->pluck('total_points', 'user_id')
            ->toArray();

        // Get referral counts in period
        $referralData = User::whereBetween('created_at', [$startDate, $endDate])
            ->select('referred_by', DB::raw('COUNT(*) as referral_count'))
            ->whereNotNull('referred_by')
            ->groupBy('referred_by')
            ->pluck('referral_count', 'referred_by')
            ->toArray();

        // Get activity scores in period
        $activityData = UserActivitySession::whereBetween('start_time', [$startDate, $endDate])
            ->select('user_id', DB::raw('SUM(duration_minutes) as total_minutes'))
            ->groupBy('user_id')
            ->pluck('total_minutes', 'user_id')
            ->toArray();

        // Combine scores
        $userIds = array_unique(array_merge(
            array_keys($pointsData),
            array_keys($referralData),
            array_keys($activityData)
        ));

        $scores = [];
        foreach ($userIds as $userId) {
            $points = $pointsData[$userId] ?? 0;
            $referralCount = $referralData[$userId] ?? 0;
            $activityMinutes = $activityData[$userId] ?? 0;

            // Calculate activity score (1 point per 10 minutes of activity)
            $activityScore = (int) ($activityMinutes / 10);

            // Calculate total score
            $referralPoints = $referralCount * ((int) $this->pointService->getSetting('points_per_referral_leaderboard', 50));
            $totalScore = $points + $referralPoints + $activityScore;

            $scores[] = [
                'user_id' => $userId,
                'points' => $points,
                'referral_count' => $referralCount,
                'activity_score' => $activityScore,
                'total_score' => $totalScore,
            ];
        }

        return $scores;
    }

    /**
     * Rank users by total score.
     */
    protected function rankUsers(array $scores): array
    {
        // Sort by total score descending
        usort($scores, fn($a, $b) => $b['total_score'] <=> $a['total_score']);

        // Assign ranks
        $rank = 1;
        $previousScore = null;

        foreach ($scores as &$score) {
            if ($previousScore !== null && $score['total_score'] < $previousScore) {
                $rank++;
            }
            $score['rank'] = $rank;
            $previousScore = $score['total_score'];
        }

        return $scores;
    }

    /**
     * Get leaderboard for a period.
     */
    public function getLeaderboard(string $period, int $limit = 50): array
    {
        return Cache::remember("leaderboard:{$period}", 300, function () use ($period, $limit) {
            $snapshots = LeaderboardSnapshot::byPeriod($period)
                ->current()
                ->orderBy('rank')
                ->limit($limit)
                ->with('user:id,name,email,avatar')
                ->get();

            return $snapshots->map(function ($snapshot) {
                return [
                    'rank' => $snapshot->rank,
                    'user_id' => $snapshot->user_id,
                    'user_name' => $snapshot->user->name ?? 'Unknown',
                    'user_email' => $snapshot->user->email ?? null,
                    'avatar' => $snapshot->user->avatar ?? null,
                    'points' => $snapshot->points,
                    'referral_count' => $snapshot->referral_count,
                    'activity_score' => $snapshot->activity_score,
                    'total_score' => $snapshot->getTotalScoreAttribute(),
                ];
            })->toArray();
        });
    }

    /**
     * Get user's rank in a period.
     */
    public function getUserRank(User $user, string $period): ?array
    {
        $snapshot = LeaderboardSnapshot::byPeriod($period)
            ->current()
            ->where('user_id', $user->id)
            ->first();

        if (!$snapshot) {
            return null;
        }

        return [
            'rank' => $snapshot->rank,
            'points' => $snapshot->points,
            'referral_count' => $snapshot->referral_count,
            'activity_score' => $snapshot->activity_score,
            'total_score' => $snapshot->getTotalScoreAttribute(),
        ];
    }

    /**
     * Get leaderboard around a user (user's rank + neighbors).
     */
    public function getLeaderboardAroundUser(User $user, string $period, int $radius = 5): array
    {
        $userRank = $this->getUserRank($user, $period);
        
        if (!$userRank) {
            return [];
        }

        $rank = $userRank['rank'];
        $minRank = max(1, $rank - $radius);
        $maxRank = $rank + $radius;

        $snapshots = LeaderboardSnapshot::byPeriod($period)
            ->current()
            ->whereBetween('rank', [$minRank, $maxRank])
            ->orderBy('rank')
            ->with('user:id,name,email,avatar')
            ->get();

        return $snapshots->map(function ($snapshot) {
            return [
                'rank' => $snapshot->rank,
                'user_id' => $snapshot->user_id,
                'user_name' => $snapshot->user->name ?? 'Unknown',
                'avatar' => $snapshot->user->avatar ?? null,
                'points' => $snapshot->points,
                'referral_count' => $snapshot->referral_count,
                'activity_score' => $snapshot->activity_score,
                'total_score' => $snapshot->getTotalScoreAttribute(),
                'is_current_user' => $snapshot->user_id === auth()->id(),
            ];
        })->toArray();
    }

    /**
     * Generate all period snapshots.
     */
    public function generateAllSnapshots(): void
    {
        $periods = ['daily', 'weekly', 'monthly', 'all_time'];
        
        foreach ($periods as $period) {
            $this->generateSnapshot($period);
        }
    }
}
