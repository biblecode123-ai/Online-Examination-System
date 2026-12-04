<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\ReferralClicked;
use App\Jobs\Affiliate\DetectFraud;
use Illuminate\Support\Facades\Log;

class HandleReferralClicked
{
    /**
     * Handle the event.
     *
     * Logs the click for audit trail and dispatches a DetectFraud job
     * to evaluate the click for fraud indicators (e.g., rapid same-IP clicks).
     */
    public function handle(ReferralClicked $event): void
    {
        // Audit log
        Log::info('Referral link clicked', [
            'click_id' => $event->click->id,
            'promoter_id' => $event->click->promoter_id,
            'referral_link_id' => $event->click->referral_link_id,
            'ip' => $event->click->ip_address,
            'is_unique' => $event->click->is_unique,
            'timestamp' => $event->click->clicked_at,
        ]);

        // Evaluate click for fraud indicators in the background
        DetectFraud::dispatch();
    }
}
