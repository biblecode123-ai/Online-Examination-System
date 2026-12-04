<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\PremiumService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class CheckPremiumEligibility implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Execute the job.
     */
    public function handle(PremiumService $premiumService): void
    {
        try {
            // Get users who are not premium but might qualify
            $users = User::where('is_active', true)
                ->where('is_premium', false)
                ->get();

            $eligibleCount = 0;
            
            foreach ($users as $user) {
                try {
                    if ($premiumService->checkPremiumEligibility($user)) {
                        $eligibleCount++;
                    }
                } catch (\Exception $e) {
                    Log::warning("Failed to check premium eligibility for user", [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info("Premium eligibility check completed", [
                'users_checked' => $users->count(),
                'eligible_users' => $eligibleCount,
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to check premium eligibility", [
                'error' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }
}
