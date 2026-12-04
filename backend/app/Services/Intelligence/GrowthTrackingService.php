<?php

namespace App\Services\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorSocialAccount;
use App\Models\Intelligence\GrowthMetric;
use App\Models\Intelligence\SocialMetric;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class GrowthTrackingService
{
    /**
     * Record a growth metric snapshot for a competitor.
     */
    public function recordMetric(
        int $competitorId,
        string $metricType,
        string $source,
        float $currentValue,
        ?float $previousValue = null,
        string $period = 'weekly',
        ?array $metadata = null
    ): GrowthMetric {
        $periodDates = $this->getPeriodDates($period);
        $growthPct = null;
        $absChange = null;

        if ($previousValue !== null && $previousValue > 0) {
            $growthPct = (($currentValue - $previousValue) / $previousValue) * 100;
            $absChange = $currentValue - $previousValue;
        }

        return GrowthMetric::create([
            'competitor_id' => $competitorId,
            'metric_type' => $metricType,
            'source' => $source,
            'current_value' => $currentValue,
            'previous_value' => $previousValue ?? 0,
            'growth_percentage' => $growthPct,
            'absolute_change' => $absChange,
            'period' => $period,
            'period_start' => $periodDates['start'],
            'period_end' => $periodDates['end'],
            'metadata' => $metadata,
            'recorded_at' => now(),
        ]);
    }

    /**
     * Calculate growth from social metrics history.
     */
    public function calculateSocialGrowth(int $accountId, string $period = 'monthly'): ?GrowthMetric
    {
        $account = CompetitorSocialAccount::with('competitor')->find($accountId);
        if (!$account) return null;

        $periodDates = $this->getPeriodDates($period);
        $current = SocialMetric::where('account_id', $accountId)
            ->where('recorded_at', '<=', $periodDates['end'])
            ->latest('recorded_at')
            ->first();

        $previous = SocialMetric::where('account_id', $accountId)
            ->where('recorded_at', '<', $periodDates['start'])
            ->latest('recorded_at')
            ->first();

        if (!$current) return null;

        return $this->recordMetric(
            $account->competitor_id,
            'followers',
            $account->channel?->name ?? 'social',
            (float) ($current->followers_count ?? 0),
            (float) ($previous?->followers_count ?? 0),
            $period
        );
    }

    /**
     * Get growth dashboard data for all competitors.
     */
    public function getGrowthDashboard(array $filters = []): array
    {
        $period = $filters['period'] ?? 'monthly';
        $metricType = $filters['metric_type'] ?? null;
        $source = $filters['source'] ?? null;

        $query = GrowthMetric::with('competitor:id,name,slug,logo');

        if ($metricType) $query->where('metric_type', $metricType);
        if ($source) $query->where('source', $source);
        if ($period) $query->where('period', $period);

        $latestMetrics = $query->latest('period_end')
            ->get()
            ->groupBy(fn($m) => $m->competitor_id . '|' . $m->metric_type . '|' . $m->source)
            ->map(fn($group) => $group->first())
            ->values();

        // Calculate averages
        $avgGrowth = $latestMetrics->avg('growth_percentage');
        $topGainers = $latestMetrics->where('growth_percentage', '>', 0)
            ->sortByDesc('growth_percentage')
            ->take(10)
            ->values();

        $topLosers = $latestMetrics->where('growth_percentage', '<', 0)
            ->sortBy('growth_percentage')
            ->take(10)
            ->values();

        return [
            'metrics' => $latestMetrics,
            'summary' => [
                'total_metrics' => $latestMetrics->count(),
                'average_growth' => round($avgGrowth ?? 0, 2),
                'positive_growth_count' => $latestMetrics->where('growth_percentage', '>', 0)->count(),
                'negative_growth_count' => $latestMetrics->where('growth_percentage', '<', 0)->count(),
                'top_gainers' => $topGainers,
                'top_losers' => $topLosers,
            ],
            'period' => $period,
        ];
    }

    /**
     * Get growth history for a specific competitor.
     */
    public function getCompetitorGrowth(int $competitorId, ?string $metricType = null, int $limit = 30): array
    {
        $query = GrowthMetric::where('competitor_id', $competitorId);

        if ($metricType) $query->where('metric_type', $metricType);

        $metrics = $query->latest('period_end')
            ->limit($limit)
            ->get()
            ->groupBy('metric_type')
            ->map(fn($group) => [
                'metric_type' => $group->first()->metric_type,
                'data' => $group->map(fn($m) => [
                    'period' => $m->period,
                    'period_start' => $m->period_start->toDateString(),
                    'period_end' => $m->period_end->toDateString(),
                    'current_value' => $m->current_value,
                    'growth_percentage' => $m->growth_percentage,
                    'absolute_change' => $m->absolute_change,
                ])->values(),
            ])
            ->values();

        return [
            'competitor_id' => $competitorId,
            'metrics' => $metrics,
        ];
    }

    /**
     * Get weekly, monthly, quarterly, yearly period date ranges.
     */
    private function getPeriodDates(string $period): array
    {
        $now = Carbon::now();
        return match ($period) {
            'weekly' => [
                'start' => $now->copy()->startOfWeek(),
                'end' => $now->copy()->endOfWeek(),
            ],
            'quarterly' => [
                'start' => $now->copy()->startOfQuarter(),
                'end' => $now->copy()->endOfQuarter(),
            ],
            'yearly' => [
                'start' => $now->copy()->startOfYear(),
                'end' => $now->copy()->endOfYear(),
            ],
            default => [ // monthly
                'start' => $now->copy()->startOfMonth(),
                'end' => $now->copy()->endOfMonth(),
            ],
        };
    }
}
