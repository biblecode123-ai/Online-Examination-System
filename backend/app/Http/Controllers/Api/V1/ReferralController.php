<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\PointsLedger;
use App\Models\PointsSetting;
use App\Models\User;
use App\Models\UserReward;
use App\Services\PointService;
use App\Services\PremiumService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * @OA\Tag(
 *     name="Referrals",
 *     description="Referral system overview, leaderboard, ledger, and settings"
 * )
 */
class ReferralController extends BaseController
{
    public function __construct(
        protected PointService $pointService,
        protected PremiumService $premiumService
    ) {}

    /**
     * GET /referrals/overview
     * Aggregate stats for the referrals dashboard.
     */
    public function overview(): JsonResponse
    {
        $now = Carbon::now();

        // Total points issued (sum of all positive ledger entries)
        $totalPointsIssued = (int) PointsLedger::where('points', '>', 0)->sum('points');

        // Active users engaged — users who earned points in last 30 days
        $activeUsersEngaged = PointsLedger::where('points', '>', 0)
            ->where('created_at', '>=', $now->copy()->subDays(30))
            ->distinct('user_id')
            ->count('user_id');

        // Referral registrations — distinct users referred via referral system
        $referralRegistrations = User::whereNotNull('referred_by')->count();

        // Premium conversions — count of premium users
        $premiumConversions = User::where('is_premium', true)->count();

        // Growth stats
        $yesterdayPoints = (int) PointsLedger::where('points', '>', 0)
            ->whereDate('created_at', $now->copy()->subDay())
            ->sum('points');
        $todayPoints = (int) PointsLedger::where('points', '>', 0)
            ->whereDate('created_at', $now)
            ->sum('points');
        $pointsGrowthRate = $yesterdayPoints > 0
            ? round((($todayPoints - $yesterdayPoints) / $yesterdayPoints) * 100, 1)
            : 0;

        // Daily growth — new referrals today
        $dailyGrowth = User::whereNotNull('referred_by')
            ->whereDate('created_at', $now)
            ->count();

        // Weekly growth
        $weeklyGrowth = User::whereNotNull('referred_by')
            ->where('created_at', '>=', $now->copy()->subDays(7))
            ->count();

        // Monthly growth
        $monthlyGrowth = User::whereNotNull('referred_by')
            ->where('created_at', '>=', $now->copy()->subDays(30))
            ->count();

        // Top referrers (users by points earned)
        $topReferrers = User::select('users.id', 'users.name', DB::raw('COALESCE(SUM(ledger.points), 0) as total_points'))
            ->join('points_ledger as ledger', 'users.id', '=', 'ledger.user_id')
            ->where('ledger.points', '>', 0)
            ->groupBy('users.id', 'users.name')
            ->orderByDesc('total_points')
            ->limit(10)
            ->get()
            ->map(function ($user) {
                $referralCount = User::where('referred_by', $user->id)->count();
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'referrals' => $referralCount,
                    'points' => (int) $user->total_points,
                ];
            });

        // Recent activity
        $recentActivity = PointsLedger::with('user')
            ->where('points', '>', 0)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get()
            ->map(function ($entry) {
                return [
                    'id' => $entry->id,
                    'user' => $entry->user?->name ?? 'Unknown',
                    'action' => $this->getActionDescription($entry),
                    'points' => $entry->points,
                    'timestamp' => $entry->created_at->toIso8601String(),
                ];
            });

        return $this->successResponse([
            'total_points_issued' => $totalPointsIssued,
            'active_users_engaged' => $activeUsersEngaged,
            'referral_registrations' => $referralRegistrations,
            'premium_conversions' => $premiumConversions,
            'growth_stats' => [
                'daily_growth' => $dailyGrowth,
                'weekly_growth' => $weeklyGrowth,
                'monthly_growth' => $monthlyGrowth,
                'points_growth_rate' => $pointsGrowthRate,
            ],
            'top_referrers' => $topReferrers,
            'recent_activity' => $recentActivity,
        ]);
    }

    /**
     * GET /referrals/leaderboard
     * Top users by points, filterable by period.
     */
    public function leaderboard(Request $request): JsonResponse
    {
        $period = $request->input('period', 'all_time');
        $limit = min((int) $request->input('limit', 50), 100);

        $query = User::select('users.id', 'users.name', 'users.email', DB::raw('COALESCE(SUM(ledger.points), 0) as total_points'))
            ->join('points_ledger as ledger', 'users.id', '=', 'ledger.user_id')
            ->where('ledger.points', '>', 0);

        // Apply period filter
        $now = Carbon::now();
        match ($period) {
            'daily' => $query->whereDate('ledger.created_at', $now),
            'weekly' => $query->where('ledger.created_at', '>=', $now->copy()->subDays(7)),
            'monthly' => $query->where('ledger.created_at', '>=', $now->copy()->subDays(30)),
            default => null, // all_time — no date filter
        };

        $leaderboard = $query->groupBy('users.id', 'users.name', 'users.email')
            ->orderByDesc('total_points')
            ->limit($limit)
            ->get()
            ->values()
            ->map(function ($user, $index) {
                return [
                    'rank' => $index + 1,
                    'user_id' => $user->id,
                    'user_name' => $user->name,
                    'user_email' => $user->email,
                    'points' => (int) $user->total_points,
                    'avatar' => null,
                ];
            });

        return $this->successResponse([
            'period' => $period,
            'data' => $leaderboard,
            'total' => count($leaderboard),
        ]);
    }

    /**
     * GET /referrals/ledger
     * Paginated point transaction history.
     */
    public function ledger(Request $request): JsonResponse
    {
        $perPage = min((int) $request->input('per_page', 20), 100);
        $sourceType = $request->input('source_type');
        $userId = $request->input('user_id');

        $query = PointsLedger::with('user')
            ->orderByDesc('created_at');

        if ($sourceType && $sourceType !== 'all') {
            $query->where('source_type', $sourceType);
        }

        if ($userId) {
            $query->where('user_id', $userId);
        }

        $paginated = $query->paginate($perPage);

        $paginated->getCollection()->transform(function ($entry) {
            return [
                'id' => $entry->id,
                'user_id' => $entry->user_id,
                'user_name' => $entry->user?->name ?? 'Unknown',
                'user_email' => $entry->user?->email ?? '',
                'points_change' => $entry->points,
                'balance_after' => $this->calculateBalanceAfter($entry),
                'source_type' => $entry->source_type,
                'description' => $this->getActionDescription($entry),
                'reference_type' => $entry->source_type,
                'reference_id' => $entry->source_id,
                'created_at' => $entry->created_at->toIso8601String(),
                'expires_at' => null,
            ];
        });

        return $this->paginatedResponse($paginated);
    }

    /**
     * GET /referrals/settings
     * Get point system settings.
     */
    public function getSettings(): JsonResponse
    {
        $settings = [
            'referral_points_per_signup' => (int) $this->pointService->getSetting('points_referral', 100),
            'referral_points_per_premium_conversion' => (int) $this->pointService->getSetting('points_premium_conversion', 500),
            'learning_points_per_minute' => (int) $this->pointService->getSetting('points_learning', 1),
            'session_points_cap' => (int) $this->pointService->getSetting('daily_cap_learning', 100),
            'daily_points_cap' => (int) $this->pointService->getSetting('daily_cap_total', 500),
            'social_media_share_points' => (int) $this->pointService->getSetting('points_social_share', 25),
            'social_media_follow_points' => (int) $this->pointService->getSetting('points_social_follow', 10),
            'max_referrals_per_user' => (int) $this->pointService->getSetting('max_referrals', 50),
            'points_expiry_days' => (int) $this->pointService->getSetting('points_expiry_days', 365),

            // Premium unlock threshold — from PremiumService settings
            'premium_unlock_threshold' => (int) $this->pointService->getSetting('premium_threshold_7_days', 300),
            'premium_7_days_threshold' => (int) $this->pointService->getSetting('premium_threshold_7_days', 300),
            'premium_30_days_threshold' => (int) $this->pointService->getSetting('premium_threshold_30_days', 1000),
            'premium_90_days_threshold' => (int) $this->pointService->getSetting('premium_threshold_90_days', 2500),
            'premium_7_days_cost' => (int) $this->pointService->getSetting('premium_cost_premium_7_days', 300),
            'premium_30_days_cost' => (int) $this->pointService->getSetting('premium_cost_premium_30_days', 1000),
            'premium_90_days_cost' => (int) $this->pointService->getSetting('premium_cost_premium_90_days', 2500),
            'max_unlocks_per_user' => (int) $this->pointService->getSetting('max_unlocks_per_user', 0),
        ];

        return $this->successResponse($settings);
    }

    /**
     * PUT /referrals/settings
     * Update point system settings.
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'referral_points_per_signup' => 'integer|min:0|max:10000',
            'referral_points_per_premium_conversion' => 'integer|min:0|max:100000',
            'learning_points_per_minute' => 'integer|min:0|max:1000',
            'session_points_cap' => 'integer|min:0|max:10000',
            'daily_points_cap' => 'integer|min:0|max:100000',
            'social_media_share_points' => 'integer|min:0|max:10000',
            'social_media_follow_points' => 'integer|min:0|max:10000',
            'max_referrals_per_user' => 'integer|min:1|max:10000',
            'points_expiry_days' => 'integer|min:1|max:3650',
            'premium_unlock_threshold' => 'integer|min:0|max:1000000',
            'premium_7_days_threshold' => 'integer|min:0|max:1000000',
            'premium_30_days_threshold' => 'integer|min:0|max:1000000',
            'premium_90_days_threshold' => 'integer|min:0|max:1000000',
            'premium_7_days_cost' => 'integer|min:0|max:1000000',
            'premium_30_days_cost' => 'integer|min:0|max:1000000',
            'premium_90_days_cost' => 'integer|min:0|max:1000000',
            'max_unlocks_per_user' => 'integer|min:0|max:1000',
        ]);

        $keyMap = [
            'referral_points_per_signup' => 'points_referral',
            'referral_points_per_premium_conversion' => 'points_premium_conversion',
            'learning_points_per_minute' => 'points_learning',
            'session_points_cap' => 'daily_cap_learning',
            'daily_points_cap' => 'daily_cap_total',
            'social_media_share_points' => 'points_social_share',
            'social_media_follow_points' => 'points_social_follow',
            'max_referrals_per_user' => 'max_referrals',
            'points_expiry_days' => 'points_expiry_days',
            'premium_unlock_threshold' => 'premium_threshold_7_days',
            'premium_7_days_threshold' => 'premium_threshold_7_days',
            'premium_30_days_threshold' => 'premium_threshold_30_days',
            'premium_90_days_threshold' => 'premium_threshold_90_days',
            'premium_7_days_cost' => 'premium_cost_premium_7_days',
            'premium_30_days_cost' => 'premium_cost_premium_30_days',
            'premium_90_days_cost' => 'premium_cost_premium_90_days',
            'max_unlocks_per_user' => 'max_unlocks_per_user',
        ];

        DB::beginTransaction();
        try {
            foreach ($validated as $key => $value) {
                $settingKey = $keyMap[$key] ?? null;
                if ($settingKey) {
                    PointsSetting::updateOrCreate(
                        ['key' => $settingKey],
                        ['value' => (string) $value, 'is_active' => true]
                    );
                }
            }

            DB::commit();
            $this->pointService->clearSettingsCache();

            return $this->successResponse(
                $this->getSettingsData(),
                'Settings updated successfully'
            );
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->errorResponse('Failed to update settings: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /referrals/premium/audit
     * Audit log: users who auto-unlocked premium via points.
     */
    public function premiumAudit(Request $request): JsonResponse
    {
        $perPage = min((int) $request->input('per_page', 20), 100);

        $rewards = UserReward::with('user')
            ->where('source', 'points_redemption')
            ->where('reward_type', 'like', 'premium_%')
            ->orderByDesc('created_at')
            ->paginate($perPage);

        $rewards->getCollection()->transform(function ($reward) {
            $meta = $reward->meta ?? [];
            return [
                'id' => $reward->id,
                'user_id' => $reward->user_id,
                'user_name' => $reward->user?->name ?? 'Unknown',
                'user_email' => $reward->user?->email ?? '',
                'reward_type' => $reward->reward_type,
                'duration_days' => $meta['duration_days'] ?? 7,
                'points_cost' => $meta['points_cost'] ?? 0,
                'status' => $reward->status,
                'start_date' => $reward->start_date?->toIso8601String(),
                'end_date' => $reward->end_date?->toIso8601String(),
                'created_at' => $reward->created_at->toIso8601String(),
            ];
        });

        return $this->paginatedResponse($rewards);
    }

    /**
     * GET /referrals/premium
     * List premium users with their subscription info.
     */
    public function premiumUsers(Request $request): JsonResponse
    {
        $perPage = min((int) $request->input('per_page', 20), 100);
        $isPremium = $request->input('is_premium');
        $subscriptionType = $request->input('subscription_type');

        $query = User::select([
            'users.id',
            'users.name',
            'users.email',
            'users.is_premium',
            'users.premium_expires_at',
            'users.created_at',
        ])->with(['rewards' => function ($q) {
            $q->where('reward_type', 'like', 'premium_%')
              ->where('status', 'active');
        }]);

        if ($isPremium !== null) {
            $query->where('is_premium', $isPremium === 'true' || $isPremium === '1');
        }

        if ($subscriptionType && $subscriptionType !== 'all') {
            match ($subscriptionType) {
                'points_unlocked' => $query->whereHas('rewards', fn($q) => $q->where('source', 'points_redemption')),
                'trial' => $query->whereHas('rewards', fn($q) => $q->where('source', 'trial')),
                default => null,
            };
        }

        $paginated = $query->orderByDesc('created_at')->paginate($perPage);

        $premiumThreshold = (int) $this->pointService->getSetting('premium_threshold_7_days', 300);

        $paginated->getCollection()->transform(function ($user) use ($premiumThreshold) {
            $activeReward = $user->rewards->first();
            $hasPointsUnlock = $activeReward && $activeReward->source === 'points_redemption';

            return [
                'id' => $user->id,
                'user_id' => $user->id,
                'user_name' => $user->name,
                'user_email' => $user->email,
                'is_premium' => $user->is_premium,
                'subscription_type' => $hasPointsUnlock
                    ? 'points_unlocked'
                    : ($user->is_premium ? 'active' : 'free'),
                'start_date' => $activeReward?->start_date?->toIso8601String(),
                'end_date' => $activeReward?->end_date?->toIso8601String() ?? $user->premium_expires_at?->toIso8601String(),
                'auto_renew' => false,
                'points_used_for_unlock' => $activeReward?->meta['points_cost'] ?? 0,
                'unlock_threshold' => $hasPointsUnlock ? $premiumThreshold : 0,
                'created_at' => $user->created_at->toIso8601String(),
            ];
        });

        return $this->paginatedResponse($paginated);
    }

    // ─── Helpers ───────────────────────────────────────

    /**
     * Get a human-readable description for a ledger entry.
     */
    protected function getActionDescription(PointsLedger $entry): string
    {
        return match ($entry->source_type) {
            'referral' => 'Referral bonus for new user signup',
            'premium_conversion' => 'Premium conversion bonus',
            'learning' => "Learning session ({$entry->points} min)",
            'social_share' => 'Social media share reward',
            'social_follow' => 'Social media follow reward',
            'premium_unlock' => 'Points redeemed for premium unlock',
            'admin_adjustment' => 'Manual adjustment by admin',
            'expiry' => 'Points expired',
            default => $entry->source_type ?? 'Point transaction',
        };
    }

    /**
     * Calculate balance after this transaction.
     */
    protected function calculateBalanceAfter(PointsLedger $entry): int
    {
        return (int) PointsLedger::where('user_id', $entry->user_id)
            ->where('id', '<=', $entry->id)
            ->sum('points');
    }

    /**
     * Get fresh settings data for response.
     */
    protected function getSettingsData(): array
    {
        return [
            'referral_points_per_signup' => (int) $this->pointService->getSetting('points_referral', 100),
            'referral_points_per_premium_conversion' => (int) $this->pointService->getSetting('points_premium_conversion', 500),
            'learning_points_per_minute' => (int) $this->pointService->getSetting('points_learning', 1),
            'session_points_cap' => (int) $this->pointService->getSetting('daily_cap_learning', 100),
            'daily_points_cap' => (int) $this->pointService->getSetting('daily_cap_total', 500),
            'social_media_share_points' => (int) $this->pointService->getSetting('points_social_share', 25),
            'social_media_follow_points' => (int) $this->pointService->getSetting('points_social_follow', 10),
            'max_referrals_per_user' => (int) $this->pointService->getSetting('max_referrals', 50),
            'points_expiry_days' => (int) $this->pointService->getSetting('points_expiry_days', 365),
            'premium_unlock_threshold' => (int) $this->pointService->getSetting('premium_threshold_7_days', 300),
            'premium_7_days_threshold' => (int) $this->pointService->getSetting('premium_threshold_7_days', 300),
            'premium_30_days_threshold' => (int) $this->pointService->getSetting('premium_threshold_30_days', 1000),
            'premium_90_days_threshold' => (int) $this->pointService->getSetting('premium_threshold_90_days', 2500),
            'premium_7_days_cost' => (int) $this->pointService->getSetting('premium_cost_premium_7_days', 300),
            'premium_30_days_cost' => (int) $this->pointService->getSetting('premium_cost_premium_30_days', 1000),
            'premium_90_days_cost' => (int) $this->pointService->getSetting('premium_cost_premium_90_days', 2500),
            'max_unlocks_per_user' => (int) $this->pointService->getSetting('max_unlocks_per_user', 0),
        ];
    }
}
