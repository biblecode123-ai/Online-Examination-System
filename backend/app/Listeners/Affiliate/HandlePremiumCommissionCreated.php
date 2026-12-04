<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\PremiumCommissionCreated;
use Illuminate\Support\Facades\Log;

class HandlePremiumCommissionCreated
{
    /**
     * Handle the event.
     *
     * Logs the premium commission for audit.
     * The commission and wallet update were already handled synchronously
     * in CommissionService::createFromPremiumPayment().
     * The ProcessPremiumCommission job is dispatched from the PaymentController
     * when a payment is approved.
     */
    public function handle(PremiumCommissionCreated $event): void
    {
        Log::info('Premium commission created', [
            'premium_commission_id' => $event->premiumCommission->id,
            'promoter_id' => $event->premiumCommission->promoter_id,
            'user_id' => $event->premiumCommission->user_id,
            'payment_id' => $event->premiumCommission->subscription_payment_id,
            'premium_amount' => $event->premiumCommission->premium_amount,
            'commission_rate' => $event->premiumCommission->commission_rate,
            'commission_amount' => $event->premiumCommission->commission_amount,
        ]);
    }
}
