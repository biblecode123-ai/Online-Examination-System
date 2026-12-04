<?php

namespace App\Jobs\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateCommission;
use App\Models\Affiliate\AffiliateUserAttribution;
use App\Models\Affiliate\AffiliateClick;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class GenerateAffiliateReports implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 600;

    protected string $period; // weekly, monthly

    public function __construct(string $period = 'weekly')
    {
        $this->period = $period;
    }

    public function handle(): void
    {
        $startDate = $this->period === 'monthly'
            ? Carbon::now()->subMonth()->startOfMonth()
            : Carbon::now()->subWeek()->startOfWeek();

        $endDate = $this->period === 'monthly'
            ? Carbon::now()->subMonth()->endOfMonth()
            : Carbon::now()->subWeek()->endOfWeek();

        Log::info("Generating {$this->period} affiliate reports", [
            'start' => $startDate->toDateString(),
            'end' => $endDate->toDateString(),
        ]);

        $promoters = AffiliatePromoter::where('status', 'active')->get();
        $reportCount = 0;

        foreach ($promoters as $promoter) {
            $referrals = AffiliateUserAttribution::where('promoter_id', $promoter->id)
                ->whereBetween('attributed_at', [$startDate, $endDate])
               ->count();

            $clicks = AffiliateClick::where('promoter_id', $promoter->id)
                ->whereBetween('clicked_at', [$startDate, $endDate])
                ->count();

            $earnings = AffiliateCommission::where('promoter_id', $promoter->id)
                ->whereBetween('created_at', [$startDate, $endDate])
                ->sum('amount');

            Log::info("Affiliate report: {$promoter->promoter_code}", [
                'period' => $this->period,
                'referrals' => $referrals,
                'clicks' => $clicks,
                'earnings' => $earnings,
            ]);

            // In a production system, this would:
            // 1. Store the report in a reports table
            // 2. Email the report to the promoter
            // 3. Store notification in the notifications table

            $reportCount++;
        }

        Log::info("{$this->period} affiliate reports generated", [
            'reports_count' => $reportCount,
        ]);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Affiliate report generation failed', [
            'period' => $this->period,
            'error' => $e->getMessage(),
        ]);
    }
}
