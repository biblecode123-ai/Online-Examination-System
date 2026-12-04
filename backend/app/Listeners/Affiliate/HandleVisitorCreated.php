<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\VisitorCreated;
use Illuminate\Support\Facades\Log;

class HandleVisitorCreated
{
    /**
     * Handle the event.
     *
     * Logs visitor creation for analytics. No heavy processing needed
     * since visitor tracking is already handled synchronously in TrackingService.
     */
    public function handle(VisitorCreated $event): void
    {
        Log::info('Affiliate visitor tracked', [
            'visitor_id' => $event->visitor->id,
            'promoter_id' => $event->visitor->promoter_id,
            'referral_link_id' => $event->visitor->referral_link_id,
            'visit_count' => $event->visitor->visit_count,
            'country' => $event->visitor->country,
            'timestamp' => $event->visitor->last_visit_at,
        ]);
    }
}
