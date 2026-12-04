<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserReward;
use Illuminate\Support\Facades\DB;

class RewardService
{
    protected PointService $pointService;
    protected PremiumService $premiumService;

    public function __construct(PointService $pointService, PremiumService $premiumService)
    {
        $this->pointService = $pointService;
        $this->premiumService = $premiumService;
    }

    /**
     * Redeem points for a reward.
     */
    public function redeemReward(User $user, string $rewardType, array $meta = []): UserReward
    {
        // Check if it's a premium reward
        if (str_starts_with($rewardType, 'premium_')) {
            return $this->premiumService->unlockPremium($user, $rewardType);
        }

        // Get reward cost from settings
        $costKey = "reward_cost_{$rewardType}";
        $pointsCost = (int) $this->pointService->getSetting($costKey, 0);

        if ($pointsCost <= 0) {
            throw new \Exception("Invalid reward type or cost not configured");
        }

        // Check if user has enough points
        $userPoints = $this->pointService->getUserPoints($user);
        if ($userPoints < $pointsCost) {
            throw new \Exception("Insufficient points. Required: {$pointsCost}, Available: {$userPoints}");
        }

        DB::beginTransaction();
        try {
            // Deduct points
            $this->pointService->deductPoints(
                $user,
                $pointsCost,
                'reward_redemption',
                null,
                array_merge($meta, ['reward_type' => $rewardType])
            );

            // Create reward
            $reward = UserReward::create([
                'user_id' => $user->id,
                'reward_type' => $rewardType,
                'status' => 'active',
                'start_date' => now(),
                'end_date' => $this->getRewardExpiry($rewardType),
                'source' => 'points_redemption',
                'meta' => array_merge($meta, ['points_cost' => $pointsCost]),
            ]);

            DB::commit();
            return $reward;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Get reward expiry date based on type.
     */
    protected function getRewardExpiry(string $rewardType): ?\Illuminate\Support\Carbon
    {
        $expiryDays = match($rewardType) {
            'discount_coupon' => 30,
            'custom_reward' => null,
            default => null,
        };

        return $expiryDays ? now()->addDays($expiryDays) : null;
    }

    /**
     * Get available rewards for redemption.
     */
    public function getAvailableRewards(): array
    {
        return [
            [
                'type' => 'premium_7_days',
                'name' => '7 Days Premium',
                'description' => 'Unlock premium features for 7 days',
                'points_cost' => (int) $this->pointService->getSetting('premium_cost_premium_7_days', 300),
                'category' => 'premium',
            ],
            [
                'type' => 'premium_30_days',
                'name' => '30 Days Premium',
                'description' => 'Unlock premium features for 30 days',
                'points_cost' => (int) $this->pointService->getSetting('premium_cost_premium_30_days', 1000),
                'category' => 'premium',
            ],
            [
                'type' => 'premium_90_days',
                'name' => '90 Days Premium',
                'description' => 'Unlock premium features for 90 days',
                'points_cost' => (int) $this->pointService->getSetting('premium_cost_premium_90_days', 2500),
                'category' => 'premium',
            ],
        ];
    }

    /**
     * Get user's rewards.
     */
    public function getUserRewards(User $user, string $status = null)
    {
        $query = $user->rewards();

        if ($status) {
            $query->where('status', $status);
        }

        return $query->orderByDesc('created_at')->get();
    }

    /**
     * Get user's active rewards.
     */
    public function getActiveRewards(User $user)
    {
        return $user->rewards()->active()->get();
    }

    /**
     * Use/redeem a reward (mark as used if applicable).
     */
    public function useReward(int $rewardId): void
    {
        $reward = UserReward::findOrFail($rewardId);

        if ($reward->status !== 'active') {
            throw new \Exception("Reward is not active");
        }

        if ($reward->isExpired()) {
            throw new \Exception("Reward has expired");
        }

        // For single-use rewards, mark as used
        if (in_array($reward->reward_type, ['discount_coupon'])) {
            $reward->update(['status' => 'expired']);
        }
    }

    /**
     * Award custom reward (admin action).
     */
    public function awardCustomReward(User $user, string $rewardType, array $meta = []): UserReward
    {
        return UserReward::create([
            'user_id' => $user->id,
            'reward_type' => $rewardType,
            'status' => 'active',
            'start_date' => now(),
            'end_date' => $this->getRewardExpiry($rewardType),
            'source' => 'admin_award',
            'meta' => $meta,
        ]);
    }

    /**
     * Check if user can redeem a reward.
     */
    public function canRedeem(User $user, string $rewardType): bool
    {
        $userPoints = $this->pointService->getUserPoints($user);
        $costKey = "reward_cost_{$rewardType}";
        $pointsCost = (int) $this->pointService->getSetting($costKey, 0);

        return $userPoints >= $pointsCost;
    }
}
