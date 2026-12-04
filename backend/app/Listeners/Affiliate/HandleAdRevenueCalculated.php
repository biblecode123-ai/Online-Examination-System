<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\AdRevenueCalculated;
use App\Jobs\Affiliate\CalculateDailyAdRevenue;
use Illuminate\Support\Facades\Log;

class HandleAdRevenueCalculated
{
    /**
     * Handle the event.
     *
     * Logs the ad revenue calculation for audit.
     * The commission was already created synchronously in RevenueCalculatorService,
     * so no additional job dispatch is needed unless re-calculation is desired.
     */
    public function handle(AdRevenueCalculated $event): void
    {
        Log::info('Ad revenue calculated', [
            'revenue_id' => $event->adRevenue->id,
            'promoter_id' => $event->adRevenue->promoter_id,
            'page_views' => $event->adRevenue->page_views,
            'rpm' => $event->adRevenue->rpm,
            'estimated_revenue' => $event->adRevenue->estimated_revenue,
            'commission_rate' => $event->adRevenue->commission_rate,
            'commission_amount' => $event->adRevenue->commission_amount,
            'date' => $event->adRevenue->revenue_date,
        ]);
    }
}
