<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserReward;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PremiumService
{
    protected PointService $pointService;

    public function __construct(PointService $pointService)
    {
        $this->pointService = $pointService;
    }

    /**
     * Check if user qualifies for premium auto-unlock.
     */
    public function checkPremiumEligibility(User $user): bool
    {
        $userPoints = $this->pointService->getUserPoints($user);
        
        // Check if user already has active premium
        if ($user->isPremium()) {
            return false;
        }

        // Check if user already has active premium reward
        if ($user->hasActivePremiumReward()) {
            return false;
        }

        // Check max unlocks per user limit (graceful — don't throw in eligibility check)
        try {
            $this->enforceMaxUnlocks($user);
        } catch (\Exception $e) {
            Log::warning('Premium unlock blocked by max_unlocks limit', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }

        // Get premium thresholds from settings
        $thresholds = [
            'premium_7_days' => (int) $this->pointService->getSetting('premium_threshold_7_days', 300),
            'premium_30_days' => (int) $this->pointService->getSetting('premium_threshold_30_days', 1000),
            'premium_90_days' => (int) $this->pointService->getSetting('premium_threshold_90_days', 2500),
        ];

        // Check if user qualifies for any premium tier
        foreach ($thresholds as $rewardType => $threshold) {
            if ($userPoints >= $threshold) {
                $this->unlockPremium($user, $rewardType);
                return true;
            }
        }

        return false;
    }

    /**
     * Unlock premium for a user.
     *
     * @param bool $autoRenew When true, the system will automatically deduct points
     *                        at the end of the unlock period to extend premium.
     */
    public function unlockPremium(User $user, string $rewardType, bool $autoRenew = false): UserReward
    {
        // Enforce max unlocks limit (skipped for auto-renewals since they use processAutoRenewals)
        $this->enforceMaxUnlocks($user);
        $durationDays = match($rewardType) {
            'premium_7_days' => 7,
            'premium_30_days' => 30,
            'premium_90_days' => 90,
            default => 7,
        };

        DB::beginTransaction();
        try {
            // Deduct points
            $pointsCost = (int) $this->pointService->getSetting("premium_cost_{$rewardType}", 0);
            if ($pointsCost > 0) {
                $this->pointService->deductPoints(
                    $user,
                    $pointsCost,
                    'premium_unlock',
                    null,
                    ['reward_type' => $rewardType]
                );
            }

            // Create reward
            $reward = UserReward::create([
                'user_id' => $user->id,
                'reward_type' => $rewardType,
                'status' => 'active',
                'start_date' => now(),
                'end_date' => now()->addDays($durationDays),
                'source' => 'points_redemption',
                'meta' => ['duration_days' => $durationDays, 'points_cost' => $pointsCost],
            ]);

            // Activate premium on user
            $user->update([
                'is_premium' => true,
                'premium_expires_at' => now()->addDays($durationDays),
            ]);

            // If auto-renew is enabled, set the flag in meta
            if ($autoRenew) {
                $meta = $reward->meta;
                $meta['auto_renew'] = true;
                $reward->update(['meta' => $meta]);
            }

            DB::commit();
            return $reward;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Manually award premium (admin action).
     */
    public function awardPremium(User $user, string $rewardType, string $source = 'admin_award'): UserReward
    {
        $durationDays = match($rewardType) {
            'premium_7_days' => 7,
            'premium_30_days' => 30,
            'premium_90_days' => 90,
            default => 7,
        };

        return UserReward::create([
            'user_id' => $user->id,
            'reward_type' => $rewardType,
            'status' => 'active',
            'start_date' => now(),
            'end_date' => now()->addDays($durationDays),
            'source' => $source,
            'meta' => ['duration_days' => $durationDays],
        ]);
    }

    /**
     * Revoke premium reward.
     */
    public function revokePremium(int $rewardId): void
    {
        $reward = UserReward::findOrFail($rewardId);
        
        DB::beginTransaction();
        try {
            $reward->update(['status' => 'revoked']);

            // Check if user has any other active premium rewards
            $user = $reward->user;
            $hasOtherActivePremium = $user->rewards()
                ->active()
                ->where('reward_type', 'like', 'premium_%')
                ->where('id', '!=', $rewardId)
                ->exists();

            if (!$hasOtherActivePremium && !$user->hasActiveSubscription()) {
                $user->update([
                    'is_premium' => false,
                    'premium_expires_at' => null,
                ]);
            }

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Get user's active premium rewards.
     */
    public function getActivePremiumRewards(User $user)
    {
        return $user->rewards()
            ->active()
            ->where('reward_type', 'like', 'premium_%')
            ->get();
    }

    /**
     * Check and expire premium rewards.
     */
    public function checkExpiredPremium(): void
    {
        $expiredRewards = UserReward::active()
            ->where('reward_type', 'like', 'premium_%')
            ->where('end_date', '<', now())
            ->get();

        foreach ($expiredRewards as $reward) {
            $reward->update(['status' => 'expired']);

            $user = $reward->user;
            $hasOtherActivePremium = $user->rewards()
                ->active()
                ->where('reward_type', 'like', 'premium_%')
                ->exists();

            if (!$hasOtherActivePremium && !$user->hasActiveSubscription()) {
                $user->update([
                    'is_premium' => false,
                    'premium_expires_at' => null,
                ]);
            }
        }
    }

    /**
     * Process auto-renewals for rewards about to expire.
     * Checks active premium rewards with auto_renew enabled that expire within next 24 hours.
     * If user has sufficient points, deducts the cost and extends premium.
     */
    public function processAutoRenewals(): array
    {
        $results = [
            'checked' => 0,
            'renewed' => 0,
            'insufficient_points' => 0,
            'failed' => 0,
            'errors' => [],
        ];

        // Find premium rewards with auto_renew enabled expiring within 24 hours
        // Uses native JSON column query; includes a 6-hour grace window for rewards
        // that recently expired but were missed by a previous run
        $expiringRewards = UserReward::where('status', 'active')
            ->where('start_date', '<=', now())
            ->where('end_date', '>=', now()->subHours(6))
            ->where('end_date', '<=', now()->addHours(24))
            ->where('reward_type', 'like', 'premium_%')
            ->where('source', 'points_redemption')
            ->where('meta->auto_renew', 'true')
            ->get();

        foreach ($expiringRewards as $reward) {
            $results['checked']++;

            try {
                $user = $reward->user;
                $meta = $reward->meta ?? [];
                $durationDays = $meta['duration_days'] ?? 7;
                $pointsCost = (int) $this->pointService->getSetting("premium_cost_{$reward->reward_type}", 0);

                if ($pointsCost <= 0) {
                    $results['failed']++;
                    continue;
                }

                // Check if user has enough points
                $userPoints = $this->pointService->getUserPoints($user);

                if ($userPoints < $pointsCost) {
                    $results['insufficient_points']++;
                    // Mark as expired — will be caught by checkExpiredPremium()
                    Log::warning('Auto-renew skipped: insufficient points', [
                        'user_id' => $user->id,
                        'reward_id' => $reward->id,
                        'user_points' => $userPoints,
                        'required_points' => $pointsCost,
                    ]);
                    continue;
                }

                DB::beginTransaction();
                try {
                    // Deduct points
                    $this->pointService->deductPoints(
                        $user,
                        $pointsCost,
                        'premium_unlock',
                        null,
                        [
                            'reward_type' => $reward->reward_type,
                            'auto_renewal' => true,
                            'previous_reward_id' => $reward->id,
                        ]
                    );

                    // Create new reward extending from previous end date
                    $newEndDate = $reward->end_date->copy()->addDays($durationDays);

                    $newReward = UserReward::create([
                        'user_id' => $user->id,
                        'reward_type' => $reward->reward_type,
                        'status' => 'active',
                        'start_date' => $reward->end_date,
                        'end_date' => $newEndDate,
                        'source' => 'points_redemption',
                        'meta' => [
                            'duration_days' => $durationDays,
                            'points_cost' => $pointsCost,
                            'auto_renew' => true,
                            'auto_renewal_of' => $reward->id,
                        ],
                    ]);

                    // Expire the old reward
                    $reward->update(['status' => 'renewed']);

                    // Update user's premium expiry
                    $user->update([
                        'is_premium' => true,
                        'premium_expires_at' => $newEndDate,
                    ]);

                    DB::commit();
                    $results['renewed']++;
                } catch (\Exception $e) {
                    DB::rollBack();
                    throw $e;
                }
            } catch (\Exception $e) {
                $results['failed']++;
                $results['errors'][] = [
                    'reward_id' => $reward->id,
                    'user_id' => $reward->user_id,
                    'error' => $e->getMessage(),
                ];
                Log::error('Auto-renew failed', [
                    'reward_id' => $reward->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $results;
    }

    /**
     * Count how many times a user has unlocked premium via points redemption.
     * Counts all statuses (active, expired, renewed, revoked) to enforce a lifetime limit.
     */
    public function getPremiumUnlockCount(User $user): int
    {
        return UserReward::where('user_id', $user->id)
            ->where('source', 'points_redemption')
            ->where('reward_type', 'like', 'premium_%')
            ->count();
    }

    /**
     * Enforce the max_unlocks_per_user setting.
     * Throws an exception if the user has reached or exceeded the limit.
     * A value of 0 means unlimited.
     */
    public function enforceMaxUnlocks(User $user): void
    {
        $maxUnlocks = (int) $this->pointService->getSetting('max_unlocks_per_user', 0);

        if ($maxUnlocks <= 0) {
            return; // Unlimited
        }

        $currentCount = $this->getPremiumUnlockCount($user);

        if ($currentCount >= $maxUnlocks) {
            throw new \Exception(
                "Premium unlock limit reached. Maximum {$maxUnlocks} unlock(s) allowed. " .
                "User #{$user->id} has already used {$currentCount} unlock(s)."
            );
        }
    }

    /**
     * Get premium redemption options.
     */
    public function getPremiumOptions(): array
    {
        return [
            [
                'type' => 'premium_7_days',
                'name' => '7 Days Premium',
                'points_cost' => (int) $this->pointService->getSetting('premium_cost_premium_7_days', 300),
                'duration_days' => 7,
            ],
            [
                'type' => 'premium_30_days',
                'name' => '30 Days Premium',
                'points_cost' => (int) $this->pointService->getSetting('premium_cost_premium_30_days', 1000),
                'duration_days' => 30,
            ],
            [
                'type' => 'premium_90_days',
                'name' => '90 Days Premium',
                'points_cost' => (int) $this->pointService->getSetting('premium_cost_premium_90_days', 2500),
                'duration_days' => 90,
            ],
        ];
    }
}
