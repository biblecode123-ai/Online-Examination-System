<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\EngagementUpdated;
use Illuminate\Support\Facades\Log;

class HandleEngagementUpdated
{
    /**
     * Handle the event.
     *
     * Logs engagement updates for audit. Daily aggregation is handled
     * by the scheduler via AggregateDailyEngagement job.
     */
    public function handle(EngagementUpdated $event): void
    {
        Log::info('Affiliate engagement updated', [
            'engagement_id' => $event->engagement->id,
            'promoter_id' => $event->engagement->promoter_id,
            'user_id' => $event->engagement->user_id,
            'page_views' => $event->engagement->page_views,
            'study_minutes' => $event->engagement->study_minutes,
            'engagement_score' => $event->engagement->engagement_score,
            'date' => $event->engagement->engagement_date,
        ]);
    }
}
