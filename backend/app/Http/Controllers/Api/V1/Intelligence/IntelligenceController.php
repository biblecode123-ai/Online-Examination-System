<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Http\Controllers\Controller;
use App\Models\Intelligence\AIInsight;
use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorSocialAccount;
use App\Models\Intelligence\CrawlerSource;
use App\Models\Intelligence\CrawlResult;
use App\Models\Intelligence\DigitalChannel;
use App\Models\Intelligence\IntelligenceAlert;
use App\Models\Intelligence\IntelligenceConnection;
use App\Models\Intelligence\IntelligenceReport;
use App\Models\Intelligence\SocialMetric;
use App\Models\PointsSetting;
use App\Services\Intelligence\IntelligenceService;
use App\Services\IntelligenceEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class IntelligenceController extends Controller
{
    public function __construct(
        protected IntelligenceService $service,
        protected IntelligenceEngineService $engineService
    ) {}

    /**
     * GET /intelligence/dashboard
     * GET /market-intelligence/dashboard
     */
    public function dashboard(): JsonResponse
    {
        return response()->json($this->service->getDashboardData());
    }

    /**
     * GET /market-intelligence/social
     * Returns paginated social accounts across all competitors.
     * Query params: page, per_page (max 100), sort_by (followers|created_at|last_checked), sort_order (asc|desc)
     */
    public function social(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        $sortBy = in_array($request->input('sort_by'), ['followers', 'created_at', 'last_checked']) ? $request->input('sort_by') : 'created_at';
        $sortOrder = $request->input('sort_order') === 'asc' ? 'asc' : 'desc';

        $accounts = CompetitorSocialAccount::with([
            'competitor:id,name',
            'channel:id,name,type',
            'metrics' => fn($q) => $q->latest('recorded_at')->limit(1),
        ])
            ->orderBy($sortBy, $sortOrder)
            ->paginate($perPage);

        $totalFollowers = (int) Cache::remember('competitor_total_followers', 300, function () {
            return CompetitorSocialAccount::sum('followers');
        });

        $accounts->getCollection()->transform(fn($account) => [
            'id' => $account->id,
            'competitor_id' => $account->competitor_id,
            'competitor_name' => $account->competitor?->name,
            'platform' => $account->channel?->name ?? 'Unknown',
            'channel_type' => $account->channel?->type,
            'handle' => $account->username ?? $account->account_name,
            'url' => $account->url,
            'followers' => (int) ($account->followers ?? 0),
            'following' => (int) ($account->following ?? 0),
            'verified' => (bool) ($account->verified ?? false),
            'engagement_rate' => $account->metrics->first()?->engagement_rate,
            'last_checked' => $account->last_checked?->toIso8601String(),
            'status' => $account->status,
        ]);

        return response()->json([
            'data' => $accounts->values(),
            'meta' => [
                'current_page' => $accounts->currentPage(),
                'per_page' => $accounts->perPage(),
                'total' => $accounts->total(),
                'last_page' => $accounts->lastPage(),
            ],
            'total_followers' => $totalFollowers,
        ]);
    }

    /**
     * GET /market-intelligence/websites
     * Returns competitor website information and tracking metadata.
     */
    public function websites(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));

        $competitors = Competitor::select(['id', 'name', 'slug', 'website', 'country', 'city', 'status'])
            ->whereNotNull('website')
            ->orderBy('name', 'asc')
            ->paginate($perPage); // eager:ok

        $competitors->getCollection()->transform(fn($c) => [
            'id' => $c->id,
            'name' => $c->name,
            'slug' => $c->slug,
            'website' => $c->website,
            'country' => $c->country,
            'city' => $c->city,
            'status' => $c->status,
        ]);

        return response()->json([
            'data' => $competitors->values(),
            'meta' => [
                'current_page' => $competitors->currentPage(),
                'per_page' => $competitors->perPage(),
                'total' => $competitors->total(),
                'last_page' => $competitors->lastPage(),
            ],
        ]);
    }

    /**
     * GET /market-intelligence/crawlers
     * Returns crawler source status and recent crawl results.
     */
    public function crawlers(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));

        $sources = CrawlerSource::withCount(['results'])
            ->with(['results' => fn($q) => $q->latest('crawled_at')->limit(1)])
            ->orderBy('name', 'asc')
            ->get()
            ->map(fn($source) => [
                'id' => $source->id,
                'name' => $source->name,
                'url' => $source->url,
                'crawl_frequency' => $source->crawl_frequency,
                'is_active' => (bool) ($source->is_active ?? false),
                'total_crawls' => $source->results_count,
                'last_crawled_at' => $source->results->first()?->crawled_at?->toIso8601String(),
                'last_result' => $source->results->first()?->data,
            ]);

        $recentCrawls = CrawlResult::with('source:id,name')
            ->latest('crawled_at')
            ->paginate($perPage);

        $recentCrawls->getCollection()->transform(fn($r) => [
            'id' => $r->id,
            'source_name' => $r->source?->name,
            'crawled_at' => $r->crawled_at?->toIso8601String(),
            'data_summary' => is_array($r->data) ? array_keys($r->data) : null,
        ]);

        return response()->json([
            'sources' => $sources,
            'recent_crawls' => $recentCrawls->values(),
            'recent_crawls_meta' => [
                'current_page' => $recentCrawls->currentPage(),
                'per_page' => $recentCrawls->perPage(),
                'total' => $recentCrawls->total(),
                'last_page' => $recentCrawls->lastPage(),
            ],
            'active_sources' => $sources->where('is_active', true)->count(),
            'total_sources' => $sources->count(),
        ]);
    }

    /**
     * GET /market-intelligence/social/{id}/metrics
     * Returns the full SocialMetric history for a given social account.
     * Chart-friendly format: [{ date, followers, engagement_rate }]
     */
    public function socialMetrics(string $id): JsonResponse
    {
        $account = CompetitorSocialAccount::with('channel:id,name')
            ->find($id);

        if (!$account) {
            return response()->json(['error' => 'Social account not found'], 404);
        }

        $metrics = SocialMetric::where('account_id', $id)
            ->orWhere(function ($q) use ($account) {
                $q->where('competitor_id', $account->competitor_id)
                  ->where('platform', $account->channel?->name);
            })
            ->orderBy('recorded_at', 'asc')
            ->get()
            ->map(fn($m) => [
                'date' => $m->recorded_at?->toIso8601String(),
                'followers' => (int) ($m->followers_count ?? 0),
                'engagement_rate' => (float) ($m->engagement_rate ?? 0),
                'platform' => $m->platform,
            ]);

        return response()->json([
            'account_id' => $id,
            'account_handle' => $account->username ?? $account->account_name,
            'platform' => $account->channel?->name ?? 'Unknown',
            'metrics' => $metrics,
            'total' => $metrics->count(),
        ]);
    }

    /**
     * POST /market-intelligence/crawlers/trigger
     */
    public function triggerCrawler(Request $request): JsonResponse
    {
        $competitorId = $request->input('competitor_id');
        $this->engineService->triggerCrawler($competitorId);
        return response()->json(['message' => 'Crawler triggered']);
    }

    /**
     * GET /market-intelligence/insights
     * Returns paginated AI-generated insights with competitor context.
     * Query params: page, per_page (max 100), sort_by (created_at|confidence_score), sort_order (asc|desc)
     */
    public function insights(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        $sortBy = in_array($request->input('sort_by'), ['created_at', 'confidence_score', 'ai_confidence_score']) ? $request->input('sort_by') : 'created_at';
        $sortOrder = $request->input('sort_order') === 'asc' ? 'asc' : 'desc';

        $insights = AIInsight::with('competitor:id,name')
            ->orderBy($sortBy, $sortOrder)
            ->paginate($perPage);

        $insights->getCollection()->transform(fn($insight) => [
            'id' => $insight->id,
            'competitor_id' => $insight->competitor_id,
            'competitor_name' => $insight->competitor?->name,
            'insight' => $insight->insight,
            'category' => $insight->category ?? 'General',
            'confidence_score' => $insight->confidence_score ?? $insight->ai_confidence_score ?? null,
            'source' => $insight->source ?? 'AI Engine',
            'created_at' => $insight->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'data' => $insights->values(),
            'meta' => [
                'current_page' => $insights->currentPage(),
                'per_page' => $insights->perPage(),
                'total' => $insights->total(),
                'last_page' => $insights->lastPage(),
            ],
        ]);
    }

    /**
     * GET /market-intelligence/reports
     * Returns paginated intelligence reports.
     * Query params: page, per_page (max 100), sort_by (created_at|generated_at), sort_order (asc|desc)
     */
    public function reports(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        $sortBy = in_array($request->input('sort_by'), ['created_at', 'generated_at']) ? $request->input('sort_by') : 'generated_at';
        $sortOrder = $request->input('sort_order') === 'asc' ? 'asc' : 'desc';

        $paginated = IntelligenceReport::orderBy($sortBy, $sortOrder)
            ->paginate($perPage); // eager:ok

        $paginated->getCollection()->transform(fn($report) => [
            'id' => $report->id,
            'title' => $report->title,
            'summary' => $report->summary,
            'generated_at' => $report->generated_at instanceof \Carbon\Carbon
                ? $report->generated_at->toIso8601String()
                : $report->generated_at,
            'created_at' => $report->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'data' => $paginated->values(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
                'last_page' => $paginated->lastPage(),
            ],
        ]);
    }

    /**
     * GET /market-intelligence/alerts
     * Returns paginated intelligence alerts.
     * Query params: page, per_page (max 100), sort_by (created_at|severity), sort_order (asc|desc)
     */
    public function alerts(Request $request): JsonResponse
    {
        $perPage = max(1, min((int) $request->input('per_page', 20), 100));
        $sortBy = in_array($request->input('sort_by'), ['created_at', 'severity']) ? $request->input('sort_by') : 'created_at';
        $sortOrder = $request->input('sort_order') === 'asc' ? 'asc' : 'desc';

        // Parse filter[severity] — comma-separated, e.g. "high,medium,low"
        $severityFilter = $request->input('filter.severity');
        $severities = $severityFilter ? array_map('trim', explode(',', $severityFilter)) : [];
        $validSeverities = ['low', 'medium', 'high', 'critical'];
        $severities = array_intersect($severities, $validSeverities);

        $query = IntelligenceAlert::query();

        if (!empty($severities)) {
            $query->whereIn('severity', $severities);
        }

        $unreadCount = (int) IntelligenceAlert::where('is_read', false)->count();

        $alerts = $query->orderBy($sortBy, $sortOrder)
            ->paginate($perPage); // eager:ok

        $alerts->getCollection()->transform(fn($alert) => [
            'id' => $alert->id,
            'competitor_id' => $alert->competitor_id ?? null,
            'message' => $alert->message,
            'severity' => $alert->severity ?? 'medium',
            'category' => $alert->category ?? 'general',
            'is_read' => (bool) ($alert->is_read ?? false),
            'created_at' => $alert->created_at?->toIso8601String(),
        ]);

        return response()->json([
            'data' => $alerts->values(),
            'meta' => [
                'current_page' => $alerts->currentPage(),
                'per_page' => $alerts->perPage(),
                'total' => $alerts->total(),
                'last_page' => $alerts->lastPage(),
            ],
            'unread_count' => $unreadCount,
        ]);
    }

    /**
     * GET /market-intelligence/settings
     * Returns intelligence-related system settings.
     */
    public function settings(): JsonResponse
    {
        $data = Cache::remember('intelligence_settings', 300, function () {
            $intelligenceSettings = PointsSetting::active()
                ->where(function ($q) {
                    $q->where('group', 'intelligence')
                      ->orWhere('key', 'like', 'intelligence_%');
                })
                ->get()
                ->map(fn($s) => [
                    'key' => $s->key,
                    'value' => $s->value,
                    'group' => $s->group,
                    'description' => $s->description,
                ]);

            $connection = IntelligenceConnection::where('status', 'ACTIVE')->first();

            return [
                'settings' => $intelligenceSettings,
                'connection' => $connection ? [
                    'id' => $connection->id,
                    'name' => $connection->name,
                    'api_url' => $connection->api_url,
                    'status' => $connection->status,
                    'connected_at' => $connection->last_synced_at?->toIso8601String(),
                ] : null,
            ];
        });

        return response()->json($data);
    }

    /**
     * POST /market-intelligence/settings
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => 'required|string',
            'value' => 'required|string',
            'group' => 'nullable|string',
            'description' => 'nullable|string',
        ]);

        PointsSetting::updateOrCreate(
            ['key' => $validated['key']],
            [
                'value' => $validated['value'],
                'group' => $validated['group'] ?? 'intelligence',
                'description' => $validated['description'] ?? null,
                'is_active' => true,
            ]
        );

        Cache::forget('intelligence_settings');

        return response()->json(['message' => 'Setting saved']);
    }
}
