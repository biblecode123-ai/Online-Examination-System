<?php

namespace App\Services\Affiliate;

use App\Events\Affiliate\AdRevenueCalculated;
use App\Models\Affiliate\AffiliateAdRevenue;
use App\Models\Affiliate\AffiliateUserEngagement;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RevenueCalculatorService
{
    public function __construct(
        protected SettingsService $settings,
        protected CommissionService $commissionService
    ) {}

    /**
     * Calculate daily ad revenue for all active promoters.
     */
    public function calculateDaily(?Carbon $date = null): array
    {
        $date = $date ?? Carbon::yesterday();
        $dateStr = $date->format('Y-m-d');
        $results = ['calculated' => 0, 'errors' => 0];

        $rpm = $this->settings->getRpm();
        $commissionRate = $this->settings->getAdCommissionRate();
        $minPageViews = $this->settings->getMinimumPageViews();

        // Get all engagements for the date with attributed users
        $engagements = AffiliateUserEngagement::where('engagement_date', $date)
            ->where('page_views', '>=', $minPageViews)
            ->get();

        foreach ($engagements as $engagement) {
            try {
                // Formula: Estimated Revenue = Page Views × (RPM / 1000)
                $estimatedRevenue = $engagement->page_views * ($rpm / 1000);
                $commissionAmount = $estimatedRevenue * ($commissionRate / 100);

                $adRevenue = AffiliateAdRevenue::create([
                    'user_id' => $engagement->user_id,
                    'promoter_id' => $engagement->promoter_id,
                    'revenue_date' => $date,
                    'page_views' => $engagement->page_views,
                    'rpm' => $rpm,
                    'estimated_revenue' => round($estimatedRevenue, 2),
                    'commission_rate' => $commissionRate,
                    'commission_amount' => round($commissionAmount, 2),
                ]);

                // Create commission record
                $this->commissionService->createFromAdRevenue($adRevenue);

                // Dispatch event for listeners
                AdRevenueCalculated::dispatch($adRevenue);

                $results['calculated']++;
            } catch (\Exception $e) {
                $results['errors']++;
                Log::error('Failed to calculate ad revenue', [
                    'promoter_id' => $engagement->promoter_id,
                    'user_id' => $engagement->user_id,
                    'date' => $dateStr,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('Daily ad revenue calculated', [
            'date' => $dateStr,
            'rpm' => $rpm,
            'commission_rate' => $commissionRate,
            'results' => $results,
        ]);

        return $results;
    }
}
