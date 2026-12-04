<?php

namespace App\Jobs;

use App\Services\LeaderboardService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateLeaderboardSnapshot implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $period;

    /**
     * Create a new job instance.
     */
    public function __construct(string $period = 'weekly')
    {
        $this->period = $period;
    }

    /**
     * Execute the job.
     */
    public function handle(LeaderboardService $leaderboardService): void
    {
        try {
            $leaderboardService->generateSnapshot($this->period);
            
            Log::info("Leaderboard snapshot generated successfully", [
                'period' => $this->period,
                'timestamp' => now()->toIso8601String(),
            ]);
        } catch (\Exception $e) {
            Log::error("Failed to generate leaderboard snapshot", [
                'period' => $this->period,
                'error' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }
}
