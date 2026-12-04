<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\UserAttributed;
use App\Jobs\Affiliate\DetectFraud;
use Illuminate\Support\Facades\Log;

class HandleUserAttributed
{
    /**
     * Handle the event.
     *
     * Logs the attribution for audit and dispatches a fraud detection scan
     * to check for self-referral, duplicate IP, or rapid registration patterns.
     */
    public function handle(UserAttributed $event): void
    {
        // Audit log
        Log::info('User attributed to promoter', [
            'user_id' => $event->attribution->user_id,
            'promoter_id' => $event->attribution->promoter_id,
            'referral_link_id' => $event->attribution->referral_link_id,
            'attribution_model' => $event->attribution->attribution_model,
            'timestamp' => $event->attribution->attributed_at,
        ]);

        // Run fraud scan in the background to check for self-referral / rapid registration
        DetectFraud::dispatch();
    }
}
