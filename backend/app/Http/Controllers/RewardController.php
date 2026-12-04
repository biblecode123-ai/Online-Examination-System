<?php

namespace App\Http\Controllers;

use App\Services\PointService;
use App\Services\PremiumService;
use App\Services\RewardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class RewardController extends Controller
{
    protected RewardService $rewardService;
    protected PremiumService $premiumService;
    protected PointService $pointService;

    public function __construct(
        RewardService $rewardService,
        PremiumService $premiumService,
        PointService $pointService
    ) {
        $this->rewardService = $rewardService;
        $this->premiumService = $premiumService;
        $this->pointService = $pointService;
    }

    /**
     * Get available rewards.
     */
    public function getAvailableRewards()
    {
        $rewards = $this->rewardService->getAvailableRewards();
        $user = Auth::user();

        // Add user's ability to redeem each reward
        $rewards = array_map(function ($reward) use ($user) {
            $reward['can_redeem'] = $this->rewardService->canRedeem($user, $reward['type']);
            return $reward;
        }, $rewards);

        return response()->json([
            'success' => true,
            'data' => $rewards,
        ]);
    }

    /**
     * Get user's rewards.
     */
    public function getUserRewards(Request $request)
    {
        $request->validate([
            'status' => 'nullable|string|in:active,expired,revoked,pending',
        ]);

        $user = Auth::user();
        $status = $request->input('status');
        $rewards = $this->rewardService->getUserRewards($user, $status);

        return response()->json([
            'success' => true,
            'data' => $rewards,
        ]);
    }

    /**
     * Redeem a reward.
     */
    public function redeemReward(Request $request)
    {
        $request->validate([
            'reward_type' => 'required|string',
        ]);

        $user = Auth::user();

        try {
            $reward = $this->rewardService->redeemReward(
                $user,
                $request->reward_type,
                $request->input('meta', [])
            );

            return response()->json([
                'success' => true,
                'data' => $reward,
                'message' => 'Reward redeemed successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Use a reward.
     */
    public function useReward(Request $request)
    {
        $request->validate([
            'reward_id' => 'required|integer|exists:user_rewards,id',
        ]);

        try {
            $this->rewardService->useReward($request->reward_id);

            return response()->json([
                'success' => true,
                'message' => 'Reward used successfully',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 400);
        }
    }

    /**
     * Get premium options.
     */
    public function getPremiumOptions()
    {
        $options = $this->premiumService->getPremiumOptions();
        $user = Auth::user();

        // Add user's ability to redeem each option
        $options = array_map(function ($option) use ($user) {
            $option['can_redeem'] = $this->rewardService->canRedeem($user, $option['type']);
            return $option;
        }, $options);

        return response()->json([
            'success' => true,
            'data' => $options,
        ]);
    }

    /**
     * Check premium eligibility.
     */
    public function checkPremiumEligibility()
    {
        $user = Auth::user();
        $eligible = $this->premiumService->checkPremiumEligibility($user);

        return response()->json([
            'success' => true,
            'data' => [
                'is_eligible' => $eligible,
                'current_points' => $this->pointService->getUserPoints($user),
                'is_premium' => $user->isPremium(),
            ],
        ]);
    }
}
