<?php

namespace App\Jobs\Affiliate;

use App\Services\Affiliate\WalletService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class UpdateWalletBalances implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function handle(WalletService $walletService): void
    {
        Log::info('Updating wallet balances...');
        $results = $walletService->updateAllBalances();
        Log::info('Wallet balances updated', $results);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Wallet balance update failed', ['error' => $e->getMessage()]);
    }
}
