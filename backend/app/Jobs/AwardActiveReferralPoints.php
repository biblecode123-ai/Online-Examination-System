<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\ReferralService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class AwardActiveReferralPoints implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Execute the job.
     */
    public function handle(ReferralService $referralService): void
    {
        try {
            // Get users who were referred in the last 7 days and are now active
            $recentReferrals = User::whereNotNull('referred_by')
                ->where('created_at', '>=', now()->subDays(7))
                ->where('is_active', true)
                ->get();

            $awardedCount = 0;
            
            foreach ($recentReferrals as $user) {
                try {
                    // Check if user has completed any meaningful activity
                    $hasActivity = $user->activitySessions()
                        ->where('start_time', '>=', now()->subDays(7))
                        ->where('duration_minutes', '>=', 10)
                        ->exists();

                    if ($hasActivity) {
                        $referralService->awardActiveReferralPoints($user);
                        $awardedCount++;
                    }
                } catch (\Exception $e) {
                    Log::warning("Failed to award active referral points", [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info("Active referral points award completed", [
                'users_checked' => $recentReferrals->count(),
                'awarded_users' => $awardedCount,
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to award active referral points", [
                'error' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }
}
