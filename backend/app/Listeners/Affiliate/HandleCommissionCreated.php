<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\CommissionCreated;
use App\Jobs\Affiliate\UpdateWalletBalances;
use Illuminate\Support\Facades\Log;

class HandleCommissionCreated
{
    /**
     * Handle the event.
     *
     * Logs the commission for audit and dispatches a wallet balance update
     * to ensure the promoter's wallet reflects the new pending/approved balance.
     */
    public function handle(CommissionCreated $event): void
    {
        // Audit log
        Log::info('Affiliate commission created', [
            'commission_id' => $event->commission->id,
            'promoter_id' => $event->commission->promoter_id,
            'type' => $event->commission->type,
            'amount' => $event->commission->amount,
            'status' => $event->commission->status,
        ]);

        // Recalculate wallet balances to reflect the new commission
        UpdateWalletBalances::dispatch();
    }
}
