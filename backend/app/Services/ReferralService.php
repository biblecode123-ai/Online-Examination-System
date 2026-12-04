<?php

namespace App\Services;

use App\Models\FraudLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ReferralService
{
    protected PointService $pointService;
    protected FraudDetectionService $fraudService;

    public function __construct(PointService $pointService, FraudDetectionService $fraudService)
    {
        $this->pointService = $pointService;
        $this->fraudService = $fraudService;
    }

    /**
     * Generate referral code for a user.
     */
    public function generateReferralCode(User $user): string
    {
        return $user->generateReferralCode();
    }

    /**
     * Validate referral code.
     */
    public function validateReferralCode(string $code): ?User
    {
        return User::where('referral_code', $code)->first();
    }

    /**
     * Process user registration with referral code.
     */
    public function processReferral(User $user, ?string $referralCode = null): bool
    {
        if (!$referralCode) {
            return false;
        }

        $referrer = $this->validateReferralCode($referralCode);
        if (!$referrer) {
            return false;
        }

        // Check for self-referral fraud
        if ($this->fraudService->isSelfReferral($user, $referrer)) {
            FraudLog::create([
                'user_id' => $user->id,
                'fraud_type' => 'self_referral',
                'severity' => 'high',
                'details' => ['referrer_id' => $referrer->id, 'attempted_code' => $referralCode],
            ]);
            return false;
        }

        DB::beginTransaction();
        try {
            // Link user to referrer
            $user->update(['referred_by' => $referrer->id]);

            // Award points to referrer for new registration
            $this->pointService->awardPoints(
                $referrer,
                'referral_register',
                $user->id,
                ['referred_user_id' => $user->id, 'referred_user_email' => $user->email]
            );

            DB::commit();
            return true;
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Award points when referred user becomes active.
     */
    public function awardActiveReferralPoints(User $user): void
    {
        if (!$user->referred_by) {
            return;
        }

        $referrer = $user->referrer;
        if (!$referrer) {
            return;
        }

        // Check if we've already awarded active points for this user
        $alreadyAwarded = \App\Models\PointsLedger::where('user_id', $referrer->id)
            ->where('source_type', 'referral_active')
            ->where('source_id', $user->id)
            ->exists();

        if ($alreadyAwarded) {
            return;
        }

        $this->pointService->awardPoints(
            $referrer,
            'referral_active',
            $user->id,
            ['referred_user_id' => $user->id, 'referred_user_email' => $user->email]
        );
    }

    /**
     * Get referral statistics for a user.
     */
    public function getReferralStats(User $user): array
    {
        $totalReferrals = $user->referrals()->count();
        $activeReferrals = $user->referrals()
            ->where('is_active', true)
            ->count();

        $pointsFromReferrals = \App\Models\PointsLedger::where('user_id', $user->id)
            ->whereIn('source_type', ['referral_register', 'referral_active'])
            ->sum('points');

        return [
            'total_referrals' => $totalReferrals,
            'active_referrals' => $activeReferrals,
            'points_from_referrals' => $pointsFromReferrals,
            'referral_code' => $user->referral_code,
            'referral_link' => $user->referral_link,
        ];
    }

    /**
     * Get top referrers.
     */
    public function getTopReferrers(int $limit = 10)
    {
        return User::withCount('referrals')
            ->orderByDesc('referrals_count')
            ->limit($limit)
            ->get()
            ->map(function ($user) {
                $pointsFromReferrals = \App\Models\PointsLedger::where('user_id', $user->id)
                    ->whereIn('source_type', ['referral_register', 'referral_active'])
                    ->sum('points');
                
                return [
                    'user_id' => $user->id,
                    'name' => $user->name,
                    'total_referrals' => $user->referrals_count,
                    'points_from_referrals' => $pointsFromReferrals,
                ];
            });
    }
}
