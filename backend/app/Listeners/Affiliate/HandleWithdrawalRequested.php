<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\WithdrawalRequested;
use Illuminate\Support\Facades\Log;

class HandleWithdrawalRequested
{
    /**
     * Handle the event.
     *
     * Logs withdrawal requests for audit trail and admin monitoring.
     * Withdrawal approval is an admin workflow done manually.
     */
    public function handle(WithdrawalRequested $event): void
    {
        Log::info('Affiliate withdrawal requested', [
            'withdrawal_id' => $event->withdrawal->id,
            'promoter_id' => $event->withdrawal->promoter_id,
            'amount' => $event->withdrawal->amount,
            'net_amount' => $event->withdrawal->net_amount,
            'fee' => $event->withdrawal->fee,
            'payment_method' => $event->withdrawal->payment_method,
            'status' => $event->withdrawal->status,
            'reference' => $event->withdrawal->transaction_reference,
        ]);
    }
}
