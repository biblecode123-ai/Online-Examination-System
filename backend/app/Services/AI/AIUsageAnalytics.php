<?php

namespace App\Services\AI;

use App\Models\AIProvider;
use App\Models\AIRequestLog;
use App\Models\AIUsageStatistic;
use Illuminate\Support\Facades\DB;

class AIUsageAnalytics
{
    /**
     * Get dashboard analytics for a date range.
     */
    public function dashboard(array $filters = []): array
    {
        $dateFrom = $filters['date_from'] ?? now()->startOfMonth();
        $dateTo = $filters['date_to'] ?? now()->endOfDay();

        $baseQuery = AIRequestLog::whereBetween('created_at', [$dateFrom, $dateTo]);

        // Today's stats
        $todayStats = AIRequestLog::whereDate('created_at', today())->selectRaw('
            COUNT(*) as total_requests,
            SUM(CASE WHEN status = \'success\' THEN 1 ELSE 0 END) as successful_requests,
            SUM(CASE WHEN status = \'failed\' THEN 1 ELSE 0 END) as failed_requests,
            COALESCE(SUM(total_tokens), 0) as total_tokens,
            COALESCE(AVG(latency_ms), 0) as avg_latency,
            COALESCE(SUM(estimated_cost), 0) as estimated_cost
        ')->first();

        // Monthly stats
        $monthlyStats = AIRequestLog::whereYear('created_at', now()->year)
            ->whereMonth('created_at', now()->month)
            ->selectRaw('
                COUNT(*) as total_requests,
                COALESCE(SUM(total_tokens), 0) as total_tokens,
                COALESCE(SUM(estimated_cost), 0) as estimated_cost
            ')->first();

        // Provider breakdown
        $providerStats = AIProvider::withCount(['requestLogs' => function ($q) use ($dateFrom, $dateTo) {
            $q->whereBetween('created_at', [$dateFrom, $dateTo]);
        }])->get()->map(function ($provider) {
            return [
                'provider_id' => $provider->id,
                'provider_name' => $provider->name,
                'provider_slug' => $provider->slug,
                'total_requests' => $provider->request_logs_count,
                'health_status' => $provider->health_status,
                'enabled' => $provider->enabled,
            ];
        });

        // Feature breakdown
        $featureStats = AIRequestLog::whereBetween('created_at', [$dateFrom, $dateTo])
            ->select('feature', DB::raw('COUNT(*) as total_requests'), DB::raw('COALESCE(SUM(total_tokens), 0) as total_tokens'))
            ->groupBy('feature')
            ->orderByDesc('total_requests')
            ->get();

        // Top providers by usage
        $topProviders = AIRequestLog::whereBetween('created_at', [$dateFrom, $dateTo])
            ->select('provider_id', DB::raw('COUNT(*) as total_requests'), DB::raw('COALESCE(SUM(total_tokens), 0) as total_tokens'))
            ->whereNotNull('provider_id')
            ->groupBy('provider_id')
            ->orderByDesc('total_requests')
            ->limit(5)
            ->with('provider:id,name,slug')
            ->get()
            ->map(fn($log) => [
                'provider_name' => $log->provider?->name ?? 'Unknown',
                'provider_slug' => $log->provider?->slug ?? 'unknown',
                'total_requests' => $log->total_requests,
                'total_tokens' => $log->total_tokens,
            ]);

        // Success rate
        $totalRequests = $baseQuery->count();
        $successfulRequests = (clone $baseQuery)->where('status', 'success')->count();
        $successRate = $totalRequests > 0 ? round(($successfulRequests / $totalRequests) * 100, 1) : 0;

        return [
            'today' => [
                'total_requests' => (int) ($todayStats->total_requests ?? 0),
                'successful_requests' => (int) ($todayStats->successful_requests ?? 0),
                'failed_requests' => (int) ($todayStats->failed_requests ?? 0),
                'total_tokens' => (int) ($todayStats->total_tokens ?? 0),
                'avg_latency_ms' => (int) round($todayStats->avg_latency ?? 0),
                'estimated_cost' => (float) ($todayStats->estimated_cost ?? 0),
            ],
            'monthly' => [
                'total_requests' => (int) ($monthlyStats->total_requests ?? 0),
                'total_tokens' => (int) ($monthlyStats->total_tokens ?? 0),
                'estimated_cost' => (float) ($monthlyStats->estimated_cost ?? 0),
            ],
            'overall' => [
                'total_requests' => $totalRequests,
                'successful_requests' => $successfulRequests,
                'success_rate' => $successRate,
                'total_tokens' => (int) ($baseQuery->sum('total_tokens') ?? 0),
                'estimated_cost' => (float) ($baseQuery->sum('estimated_cost') ?? 0),
            ],
            'by_provider' => $providerStats,
            'by_feature' => $featureStats,
            'top_providers' => $topProviders,
        ];
    }

    /**
     * Get all request logs with optional filtering.
     */
    public function getLogs(array $filters = [], int $perPage = 20)
    {
        $query = AIRequestLog::with(['provider:id,name,slug', 'user:id,name,email'])
            ->latest();

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['feature'])) {
            $query->where('feature', $filters['feature']);
        }

        if (!empty($filters['provider_id'])) {
            $query->where('provider_id', $filters['provider_id']);
        }

        if (!empty($filters['date_from'])) {
            $query->whereDate('created_at', '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate('created_at', '<=', $filters['date_to']);
        }

        return $query->paginate($perPage);
    }

    /**
     * Aggregate daily usage into statistics table.
     */
    public function aggregateDailyUsage(): int
    {
        $yesterday = now()->subDay()->toDateString();

        $logs = AIRequestLog::whereDate('created_at', $yesterday)
            ->selectRaw('
                provider_id,
                feature,
                DATE(created_at) as date,
                COUNT(*) as total_requests,
                SUM(CASE WHEN status = \'success\' THEN 1 ELSE 0 END) as successful_requests,
                SUM(CASE WHEN status = \'failed\' THEN 1 ELSE 0 END) as failed_requests,
                COALESCE(SUM(total_tokens), 0) as total_tokens,
                COALESCE(SUM(latency_ms), 0) as total_latency_ms,
                COALESCE(SUM(estimated_cost), 0) as estimated_cost
            ')
            ->groupBy('provider_id', 'feature', 'date')
            ->get();

        $created = 0;

        foreach ($logs as $log) {
            AIUsageStatistic::updateOrCreate(
                [
                    'provider_id' => $log->provider_id,
                    'feature' => $log->feature,
                    'date' => $yesterday,
                ],
                [
                    'total_requests' => $log->total_requests,
                    'successful_requests' => $log->successful_requests,
                    'failed_requests' => $log->failed_requests,
                    'total_tokens' => $log->total_tokens,
                    'total_latency_ms' => $log->total_latency_ms,
                    'estimated_cost' => $log->estimated_cost,
                ]
            );
            $created++;
        }

        return $created;
    }
}
