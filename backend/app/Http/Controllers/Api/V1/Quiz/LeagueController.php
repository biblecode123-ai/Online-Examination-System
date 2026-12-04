<?php

namespace App\Http\Controllers\Api\V1\Quiz;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\League;
use App\Models\LeagueLeaderboard;
use App\Models\LeagueMembership;
use App\Services\Quiz\QuizService;
use Illuminate\Http\Request;

/**
 * League API for students. A League is an admin-created competition group
 * with NO time interval of its own — each Quiz owns its availability window.
 */
class LeagueController extends BaseController
{
    public function __construct(private QuizService $quiz)
    {
    }

    public function index()
    {
        $leagues = League::where('is_active', true)
            ->withCount('memberships')
            ->orderBy('tier_order')
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $leagues->map(fn (League $league) => $this->payload($league))->values(),
        ]);
    }

    public function show(Request $request, $id)
    {
        $league = League::withCount('memberships')->findOrFail($id);

        $payload = $this->payload($league);

        if ($request->user()) {
            $membership = LeagueMembership::where('user_id', $request->user()->id)
                ->where('league_id', $league->id)
                ->first();

            $payload['my_membership'] = $membership ? [
                'is_active' => (bool) $membership->is_active,
                'joined_at' => $membership->joined_at,
                'total_xp_earned' => (int) $membership->total_xp_earned,
                'quizzes_completed' => (int) $membership->quizzes_completed,
                'rank' => $this->quiz->leagueRank($league->id, $request->user()->id, LeagueLeaderboard::PERIOD_ALL_TIME),
            ] : null;
        }

        return response()->json(['success' => true, 'data' => $payload]);
    }

    public function leaderboard(Request $request, $id)
    {
        $league = League::findOrFail($id);
        $period = $request->query('period', LeagueLeaderboard::PERIOD_ALL_TIME);

        if (! in_array($period, LeagueLeaderboard::PERIODS, true)) {
            return response()->json(['success' => false, 'message' => 'Invalid period.'], 422);
        }

        return response()->json([
            'success' => true,
            'data' => $this->quiz->leagueLeaderboard($league, $period, (int) $request->get('limit', 50)),
        ]);
    }

    /** Join a league. Only active members earn that league's points. */
    public function join(Request $request, $id)
    {
        $league = League::findOrFail($id);

        if (! $league->is_active) {
            return response()->json(['success' => false, 'message' => 'This League is not active.'], 422);
        }

        $membership = LeagueMembership::updateOrCreate(
            ['user_id' => $request->user()->id, 'league_id' => $league->id],
            ['is_active' => true, 'joined_at' => now()]
        );

        return response()->json([
            'success' => true,
            'message' => "Joined {$league->name}.",
            'data' => ['id' => $membership->id, 'league_id' => $league->id],
        ]);
    }

    /**
     * Student leaves a league. The membership row is kept (XP history stays
     * coherent) but marked inactive, so league leaderboards stop counting
     * future contributions — mirroring QuizService's is_active checks.
     */
    public function leave(Request $request, $id)
    {
        $league = League::findOrFail($id);

        $membership = LeagueMembership::where('user_id', $request->user()->id)
            ->where('league_id', $league->id)
            ->first();

        if (! $membership || ! $membership->is_active) {
            return response()->json(['success' => false, 'message' => 'You are not a member of this League.'], 422);
        }

        $membership->is_active = false;
        $membership->save();

        return response()->json([
            'success' => true,
            'message' => "Left {$league->name}.",
            'data' => ['id' => $membership->id, 'league_id' => $league->id, 'is_active' => false],
        ]);
    }

    public function myLeagues(Request $request)
    {
        $memberships = LeagueMembership::where('user_id', $request->user()->id)
            ->where('is_active', true)
            ->with('league')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $memberships->map(fn ($membership) => [
                'league' => [
                    'id' => $membership->league->id,
                    'name' => $membership->league->name,
                    'slug' => $membership->league->slug,
                ],
                'total_xp_earned' => (int) $membership->total_xp_earned,
                'quizzes_completed' => (int) $membership->quizzes_completed,
                'rank' => $this->quiz->leagueRank($membership->league_id, $request->user()->id, LeagueLeaderboard::PERIOD_ALL_TIME),
            ])->values(),
        ]);
    }

    private function payload(League $league): array
    {
        return [
            'id' => $league->id,
            'name' => $league->name,
            'slug' => $league->slug,
            'description' => $league->description,
            'icon' => $league->icon,
            'is_active' => (bool) $league->is_active,
            'members_count' => (int) ($league->memberships_count ?? 0),
        ];
    }
}
