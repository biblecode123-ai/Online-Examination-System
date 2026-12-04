<?php

namespace App\Jobs\Affiliate;

use App\Services\Affiliate\CommissionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ReleasePendingCommissions implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function handle(CommissionService $commissionService): void
    {
        Log::info('Releasing pending commissions...');
        $count = $commissionService->releasePending();
        Log::info("Released {$count} pending commissions");
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Commission release failed', ['error' => $e->getMessage()]);
    }
}
