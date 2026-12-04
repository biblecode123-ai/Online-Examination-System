<?php

namespace App\Http\Controllers\Api\V1\Intelligence;

use App\Http\Controllers\Controller;
use App\Services\Intelligence\GrowthTrackingService;
use App\Services\Intelligence\CompetitorScoringService;
use App\Services\Intelligence\RevenueIntelligenceService;
use App\Services\Intelligence\AIAnalysisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class GrowthController extends Controller
{
    private const CACHE_TTL = 300; // 5 minutes

    public function __construct(
        private GrowthTrackingService $growthService,
        private CompetitorScoringService $scoringService,
        private RevenueIntelligenceService $revenueService,
        private AIAnalysisService $aiService
    ) {}

    // ─── GROWTH TRACKING ─────────────────────────────────

    public function growthDashboard(Request $request): JsonResponse
    {
        $filters = $request->only(['period', 'metric_type', 'source']);
        $cacheKey = 'growth_dashboard_' . md5(json_encode($filters));

        $data = Cache::remember($cacheKey, self::CACHE_TTL, function () use ($filters) {
            return $this->growthService->getGrowthDashboard($filters);
        });

        return response()->json($data);
    }

    public function competitorGrowth(Request $request, int $id): JsonResponse
    {
        $metricType = $request->input('metric_type');
        $limit = min((int) $request->input('limit', 30), 100);
        $cacheKey = "growth_competitor_{$id}_" . ($metricType ?? 'all') . "_{$limit}";

        $data = Cache::remember($cacheKey, self::CACHE_TTL, function () use ($id, $metricType, $limit) {
            return $this->growthService->getCompetitorGrowth($id, $metricType, $limit);
        });

        return response()->json($data);
    }

    // ─── COMPETITOR RANKING ──────────────────────────────

    public function rankingDashboard(): JsonResponse
    {
        $data = Cache::remember('competitor_ranking_dashboard', self::CACHE_TTL, function () {
            return $this->scoringService->getRankingDashboard();
        });

        return response()->json($data);
    }

    public function recalculateScores(): JsonResponse
    {
        Cache::forget('competitor_ranking_dashboard');
        Cache::forget('growth_dashboard_*');
        $results = $this->scoringService->calculateAllScores();
        return response()->json([
            'message' => 'Scores recalculated and rankings updated',
            'competitors_processed' => count($results),
        ]);
    }

    // ─── REVENUE INTELLIGENCE ────────────────────────────

    public function revenueEstimates(): JsonResponse
    {
        $data = Cache::remember('revenue_estimates', self::CACHE_TTL, function () {
            return $this->revenueService->getAllEstimates();
        });

        return response()->json($data);
    }

    public function estimateCompetitorRevenue(int $id): JsonResponse
    {
        Cache::forget('revenue_estimates');
        $estimate = $this->revenueService->estimateRevenue($id);
        return response()->json([
            'message' => 'Revenue estimate generated',
            'data' => $estimate->load('competitor:id,name,slug'),
            'disclaimer' => 'This is an AI-generated estimate based on public signals. Not actual financial data.',
        ]);
    }

    // ─── AI ANALYSIS ─────────────────────────────────────

    public function weeklySummary(Request $request): JsonResponse
    {
        $competitorIds = $request->input('competitor_ids', []);
        if (empty($competitorIds)) {
            return response()->json(['error' => 'competitor_ids is required'], 422);
        }
        $result = $this->aiService->weeklySummary($competitorIds);
        return response()->json(['data' => $result]);
    }

    public function swotAnalysis(int $id): JsonResponse
    {
        $cacheKey = "swot_analysis_{$id}";
        $result = Cache::remember($cacheKey, self::CACHE_TTL, function () use ($id) {
            return $this->aiService->swotAnalysis($id);
        });
        return response()->json(['data' => $result]);
    }

    public function growthAnalysis(Request $request): JsonResponse
    {
        $competitorIds = $request->input('competitor_ids', []);
        if (empty($competitorIds)) {
            return response()->json(['error' => 'competitor_ids is required'], 422);
        }
        $result = $this->aiService->growthAnalysis($competitorIds);
        return response()->json(['data' => $result]);
    }

    public function marketOpportunities(Request $request): JsonResponse
    {
        $competitorIds = $request->input('competitor_ids', []);
        if (empty($competitorIds)) {
            return response()->json(['error' => 'competitor_ids is required'], 422);
        }
        $result = $this->aiService->marketOpportunities($competitorIds);
        return response()->json(['data' => $result]);
    }

    public function threatDetection(Request $request): JsonResponse
    {
        $competitorIds = $request->input('competitor_ids', []);
        if (empty($competitorIds)) {
            return response()->json(['error' => 'competitor_ids is required'], 422);
        }
        $result = $this->aiService->threatDetection($competitorIds);
        return response()->json(['data' => $result]);
    }

    public function strategicRecommendations(Request $request): JsonResponse
    {
        $competitorIds = $request->input('competitor_ids', []);
        if (empty($competitorIds)) {
            return response()->json(['error' => 'competitor_ids is required'], 422);
        }
        $result = $this->aiService->strategicRecommendations($competitorIds);
        return response()->json(['data' => $result]);
    }

    public function customerPainPoints(Request $request): JsonResponse
    {
        $competitorIds = $request->input('competitor_ids', []);
        if (empty($competitorIds)) {
            return response()->json(['error' => 'competitor_ids is required'], 422);
        }
        $result = $this->aiService->customerPainPoints($competitorIds);
        return response()->json(['data' => $result]);
    }
}
