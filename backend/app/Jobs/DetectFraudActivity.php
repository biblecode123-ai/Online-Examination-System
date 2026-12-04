<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\FraudDetectionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DetectFraudActivity implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Execute the job.
     */
    public function handle(FraudDetectionService $fraudService): void
    {
        try {
            // Get active users from the last 24 hours
            $activeUsers = User::where('is_active', true)
                ->whereHas('activitySessions', function ($query) {
                    $query->where('start_time', '>=', now()->subHours(24));
                })
                ->get();

            $flaggedCount = 0;
            
            foreach ($activeUsers as $user) {
                try {
                    // Check for abnormal activity patterns
                    if ($fraudService->checkAbnormalActivity($user)) {
                        $flaggedCount++;
                    }
                } catch (\Exception $e) {
                    Log::warning("Failed to check fraud for user", [
                        'user_id' => $user->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            Log::info("Fraud detection check completed", [
                'users_checked' => $activeUsers->count(),
                'flagged_users' => $flaggedCount,
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to detect fraud activity", [
                'error' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }
}
