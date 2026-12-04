<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\WithdrawalApproved;
use Illuminate\Support\Facades\Log;

class HandleWithdrawalApproved
{
    /**
     * Handle the event.
     *
     * Logs withdrawal approval for audit trail.
     * Wallet balance movement (approved → paid) is handled
     * in WithdrawalService::markAsPaid().
     */
    public function handle(WithdrawalApproved $event): void
    {
        Log::info('Affiliate withdrawal approved', [
            'withdrawal_id' => $event->withdrawal->id,
            'promoter_id' => $event->withdrawal->promoter_id,
            'amount' => $event->withdrawal->amount,
            'net_amount' => $event->withdrawal->net_amount,
            'payment_method' => $event->withdrawal->payment_method,
            'approved_by' => $event->withdrawal->approved_by,
            'approved_at' => $event->withdrawal->approved_at,
        ]);
    }
}
