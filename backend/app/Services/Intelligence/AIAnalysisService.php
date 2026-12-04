<?php

namespace App\Services\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorScore;
use App\Models\Intelligence\CompetitorRanking;
use App\Models\Intelligence\GrowthMetric;
use App\Services\AI\OpenAIService;

class AIAnalysisService
{
    public function __construct(
        private OpenAIService $ai
    ) {}

    /**
     * Generate a weekly competitor summary.
     */
    public function weeklySummary(array $competitorIds): array
    {
        $data = $this->buildCompetitorContext($competitorIds);
        $systemPrompt = 'You are a competitive intelligence analyst. Generate a concise weekly summary. Return valid JSON only.';
        $userPrompt = "Based on this competitor data, generate a weekly summary:\n\n" . json_encode($data) . "\n\nReturn JSON: {\"summary\":\"...\",\"key_changes\":[...],\"top_movers\":[...],\"warnings\":[...]}";

        return $this->ai->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Generate SWOT analysis for a specific competitor.
     */
    public function swotAnalysis(int $competitorId): array
    {
        $competitor = Competitor::with(['products', 'features', 'socialAccounts', 'pricing'])->findOrFail($competitorId);
        $systemPrompt = 'You are a strategic analyst. Generate a SWOT analysis. Return valid JSON only.';
        $userPrompt = "Generate SWOT for this competitor:\n\n" . json_encode($competitor->toArray()) . "\n\nReturn JSON: {\"strengths\":[...],\"weaknesses\":[...],\"opportunities\":[...],\"threats\":[...],\"overall_assessment\":\"...\"}";

        return $this->ai->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Generate growth analysis comparing Ofijan to competitors.
     */
    public function growthAnalysis(array $competitorIds): array
    {
        $metrics = GrowthMetric::with('competitor:id,name')
            ->whereIn('competitor_id', $competitorIds)
            ->latest('period_end')
            ->limit(50)
            ->get();

        $systemPrompt = 'You are a growth analyst. Compare growth metrics and identify trends. Return valid JSON only.';
        $userPrompt = "Analyze these growth metrics:\n\n" . json_encode($metrics->toArray()) . "\n\nReturn JSON: {\"fastest_growing\":\"...\",\"trends\":[...],\"ofijan_position\":\"...\",\"recommendations\":[...]}";

        return $this->ai->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Generate market opportunity analysis.
     */
    public function marketOpportunities(array $competitorIds): array
    {
        $rankings = CompetitorRanking::with('competitor:id,name,slug')
            ->whereIn('competitor_id', $competitorIds)
            ->orderBy('overall_rank')
            ->get();

        $systemPrompt = 'You are a market intelligence analyst. Identify gaps and opportunities. Return valid JSON only.';
        $userPrompt = "Based on competitor rankings, identify market opportunities:\n\n" . json_encode($rankings->toArray()) . "\n\nReturn JSON: {\"opportunities\":[...],\"gaps\":[...],\"recommended_actions\":[...],\"priority\":\"...\"}";

        return $this->ai->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Detect competitive threats.
     */
    public function threatDetection(array $competitorIds): array
    {
        if (empty($competitorIds)) {
            return ['error' => 'No competitor IDs provided', 'threats' => []];
        }
        $competitors = Competitor::with(['products', 'features', 'socialAccounts'])
            ->whereIn('id', $competitorIds)
            ->get();

        $systemPrompt = 'You are a competitive threat analyst. Identify emerging threats. Return valid JSON only.';
        $userPrompt = "Analyze these competitors for threats:\n\n" . json_encode($competitors->toArray()) . "\n\nReturn JSON: {\"threats\":[{\"competitor\":\"...\",\"threat_type\":\"...\",\"severity\":\"high|medium|low\",\"description\":\"...\"}],\"overall_risk\":\"...\",\"recommended_defense\":[...]}";

        return $this->ai->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Analyze customer pain points from reviews and social signals.
     */
    public function customerPainPoints(array $competitorIds): array
    {
        if (empty($competitorIds)) {
            return ['error' => 'No competitor IDs provided', 'pain_points' => []];
        }
        $competitors = Competitor::with(['products', 'socialAccounts'])
            ->whereIn('id', $competitorIds)
            ->get();

        $systemPrompt = 'You are a customer experience analyst. Identify common customer complaints and pain points across competitors. Return valid JSON only.';
        $userPrompt = "Analyze customer pain points from this competitive data:\n\n" . json_encode($competitors->toArray()) . "\n\nReturn JSON: {\"pain_points\":[{\"competitor\":\"...\",\"issue\":\"...\",\"severity\":\"high|medium|low\",\"frequency\":\"common|occasional|rare\"}],\"opportunities_for_ofijan\":[...],\"customer_needs\":[...]}";

        return $this->ai->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Generate strategic recommendations.
     */
    public function strategicRecommendations(array $competitorIds): array
    {
        $scores = CompetitorScore::with('competitor:id,name')
            ->whereIn('competitor_id', $competitorIds)
            ->get()
            ->groupBy('competitor_id');

        $systemPrompt = 'You are a strategy consultant. Generate actionable recommendations. Return valid JSON only.';
        $userPrompt = "Based on competitor scores, recommend strategies:\n\n" . json_encode($scores->toArray()) . "\n\nReturn JSON: {\"product_recommendations\":[...],\"marketing_recommendations\":[...],\"pricing_recommendations\":[...],\"priority_actions\":[...]}";

        return $this->ai->generateStructuredResponse($systemPrompt, $userPrompt);
    }

    /**
     * Build competitor context data for AI prompts.
     */
    private function buildCompetitorContext(array $competitorIds): array
    {
        if (empty($competitorIds)) {
            return ['competitors' => []];
        }
        $competitors = Competitor::with(['products', 'features', 'socialAccounts', 'pricing'])
            ->whereIn('id', $competitorIds)
            ->get()
            ->map(fn($c) => [
                'id' => $c->id,
                'name' => $c->name,
                'website' => $c->website,
                'business_model' => $c->business_model,
                'target_market' => $c->target_market,
                'company_size' => $c->company_size,
                'threat_score' => $c->threat_score,
                'threat_level' => $c->threat_level,
                'products_count' => $c->products->count(),
                'features_count' => $c->features->count(),
                'social_accounts' => $c->socialAccounts->count(),
                'total_followers' => $c->socialAccounts->sum('followers'),
                'pricing_count' => $c->pricing->count(),
            ]);

        return ['competitors' => $competitors];
    }
}
