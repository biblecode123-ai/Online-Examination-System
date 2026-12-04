<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\WalletUpdated;
use Illuminate\Support\Facades\Log;

class HandleWalletUpdated
{
    /**
     * Handle the event.
     *
     * Logs wallet changes for audit trail and balance reconciliation.
     * Wallet operations are already transactional in WalletService.
     */
    public function handle(WalletUpdated $event): void
    {
        Log::info('Affiliate wallet updated', [
            'wallet_id' => $event->wallet->id,
            'promoter_id' => $event->wallet->promoter_id,
            'action' => $event->action,
            'amount' => $event->amount,
            'pending_balance' => $event->wallet->pending_balance,
            'approved_balance' => $event->wallet->approved_balance,
            'paid_balance' => $event->wallet->paid_balance,
            'withdrawable_balance' => $event->wallet->withdrawable_balance,
        ]);
    }
}
