<?php

namespace App\Jobs;

use App\Services\PremiumService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ExpirePremiumRewards implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * Execute the job.
     */
    public function handle(PremiumService $premiumService): void
    {
        try {
            $premiumService->checkExpiredPremium();
            
            Log::info("Premium rewards expiration check completed", [
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to expire premium rewards", [
                'error' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }
}
