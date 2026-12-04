<?php

namespace App\Http\Controllers;

use App\Services\LeaderboardService;
use App\Services\PointService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PointsLeaderboardController extends Controller
{
    protected LeaderboardService $leaderboardService;
    protected PointService $pointService;

    public function __construct(
        LeaderboardService $leaderboardService,
        PointService $pointService
    ) {
        $this->leaderboardService = $leaderboardService;
        $this->pointService = $pointService;
    }

    /**
     * Get leaderboard for a period.
     */
    public function getLeaderboard(Request $request)
    {
        $request->validate([
            'period' => 'nullable|string|in:daily,weekly,monthly,all_time',
            'limit' => 'nullable|integer|min:1|max:100',
        ]);

        $period = $request->input('period', 'weekly');
        $limit = $request->input('limit', 50);

        $leaderboard = $this->leaderboardService->getLeaderboard($period, $limit);

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'leaderboard' => $leaderboard,
            ],
        ]);
    }

    /**
     * Get user's rank in leaderboard.
     */
    public function getUserRank(Request $request)
    {
        $request->validate([
            'period' => 'nullable|string|in:daily,weekly,monthly,all_time',
        ]);

        $user = Auth::user();
        $period = $request->input('period', 'weekly');

        $rank = $this->leaderboardService->getUserRank($user, $period);

        return response()->json([
            'success' => true,
            'data' => $rank,
        ]);
    }

    /**
     * Get leaderboard around user.
     */
    public function getLeaderboardAroundUser(Request $request)
    {
        $request->validate([
            'period' => 'nullable|string|in:daily,weekly,monthly,all_time',
            'radius' => 'nullable|integer|min:1|max:20',
        ]);

        $user = Auth::user();
        $period = $request->input('period', 'weekly');
        $radius = $request->input('radius', 5);

        $leaderboard = $this->leaderboardService->getLeaderboardAroundUser($user, $period, $radius);

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'leaderboard' => $leaderboard,
            ],
        ]);
    }

    /**
     * Get top referrers.
     */
    public function getTopReferrers(Request $request)
    {
        $request->validate([
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $limit = $request->input('limit', 10);
        $topReferrers = app(\App\Services\ReferralService::class)->getTopReferrers($limit);

        return response()->json([
            'success' => true,
            'data' => $topReferrers,
        ]);
    }
}
