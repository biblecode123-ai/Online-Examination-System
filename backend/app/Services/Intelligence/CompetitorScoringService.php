<?php

namespace App\Services\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorScore;
use App\Models\Intelligence\CompetitorRanking;
use App\Models\Intelligence\CompetitorSocialAccount;
use App\Models\Intelligence\CompetitorFeature;
use App\Models\Intelligence\CompetitorProduct;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CompetitorScoringService
{
    /**
     * Calculate scores across all categories for all active competitors.
     */
    public function calculateAllScores(): array
    {
        // Batch-load all competitors with their relationships to avoid N+1
        $competitors = Competitor::with(['socialAccounts', 'products', 'features', 'pricing'])
            ->where('status', 'ACTIVE')
            ->get();

        $results = [];

        foreach ($competitors as $competitor) {
            $scores = [];

            $scores['social_media'] = $this->scoreSocialMediaByAccounts($competitor->socialAccounts);
            $scores['product'] = $this->scoreProductByData($competitor->products, $competitor->website);
            $scores['features'] = $this->scoreFeaturesByCount($competitor->features->count());
            $scores['market_presence'] = $this->scoreMarketPresenceByModel($competitor);

            foreach ($scores as $category => $data) {
                CompetitorScore::updateOrCreate(
                    ['competitor_id' => $competitor->id, 'category' => $category],
                    [
                        'score' => $data['score'],
                        'weight' => $data['weight'],
                        'factors' => $data['factors'] ?? [],
                        'calculated_at' => now(),
                    ]
                );
            }

            $results[$competitor->id] = $scores;
        }

        // After scoring, calculate rankings
        $this->calculateRankings();

        return $results;
    }

    /**
     * Calculate all category scores for a single competitor.
     */
    public function calculateCompetitorScores(int $competitorId): array
    {
        $scores = [];

        $scores['social_media'] = $this->scoreSocialMedia($competitorId);
        $scores['product'] = $this->scoreProduct($competitorId);
        $scores['features'] = $this->scoreFeatures($competitorId);
        $scores['market_presence'] = $this->scoreMarketPresence($competitorId);

        foreach ($scores as $category => $data) {
            CompetitorScore::updateOrCreate(
                ['competitor_id' => $competitorId, 'category' => $category],
                [
                    'score' => $data['score'],
                    'weight' => $data['weight'],
                    'factors' => $data['factors'] ?? [],
                    'calculated_at' => now(),
                ]
            );
        }

        return $scores;
    }

    /**
     * Score based on social media presence.
     */
    private function scoreSocialMediaByAccounts($accounts): array
    {
        $totalFollowers = $accounts->sum('followers');
        $platformCount = $accounts->count();
        $hasVerified = $accounts->where('verified', true)->isNotEmpty();

        $score = 0;
        $factors = [];

        if ($totalFollowers > 1000000) { $score += 40; $factors[] = '1M+ followers'; }
        elseif ($totalFollowers > 100000) { $score += 30; $factors[] = '100K+ followers'; }
        elseif ($totalFollowers > 10000) { $score += 20; $factors[] = '10K+ followers'; }
        elseif ($totalFollowers > 0) { $score += 10; $factors[] = 'Has followers'; }

        if ($platformCount >= 4) { $score += 20; $factors[] = '4+ platforms'; }
        elseif ($platformCount >= 2) { $score += 10; $factors[] = '2+ platforms'; }

        if ($hasVerified) { $score += 15; $factors[] = 'Verified accounts'; }

        return ['score' => min($score, 100), 'weight' => 1.0, 'factors' => $factors];
    }

    /**
     * Score based on product offering.
     */
    private function scoreProductByData($products, ?string $website): array
    {
        $productCount = $products->count();
        $score = 0;
        $factors = [];

        if ($productCount >= 5) { $score += 40; $factors[] = '5+ products'; }
        elseif ($productCount >= 2) { $score += 25; $factors[] = '2+ products'; }
        elseif ($productCount >= 1) { $score += 15; $factors[] = 'Has products'; }

        // Has website
        if ($website) {
            $score += 20;
            $factors[] = 'Has website';
        }

        return ['score' => min($score, 100), 'weight' => 1.2, 'factors' => $factors];
    }

    /**
     * Score based on feature richness.
     */
    private function scoreFeaturesByCount(int $features): array
    {
        $score = 0;
        $factors = [];

        if ($features >= 20) { $score += 50; $factors[] = '20+ features'; }
        elseif ($features >= 10) { $score += 35; $factors[] = '10+ features'; }
        elseif ($features >= 5) { $score += 20; $factors[] = '5+ features'; }
        elseif ($features >= 1) { $score += 10; $factors[] = 'Has features'; }

        return ['score' => min($score, 100), 'weight' => 1.0, 'factors' => $factors];
    }

    /**
     * Score based on market presence (funding, size, reach).
     */
    private function scoreMarketPresenceByModel($competitor): array
    {
        $score = 0;
        $factors = [];

        if (!$competitor) return ['score' => 0, 'weight' => 1.0, 'factors' => []];

        if ($competitor->company_size === 'enterprise') { $score += 30; $factors[] = 'Enterprise size'; }
        elseif ($competitor->company_size === 'mid') { $score += 20; $factors[] = 'Mid-size'; }
        elseif ($competitor->company_size === 'startup') { $score += 10; $factors[] = 'Startup'; }

        if ($competitor->funding_stage === 'series_c' || $competitor->funding_stage === 'series_d') {
            $score += 25; $factors[] = 'Series C/D funded';
        } elseif ($competitor->funding_stage === 'series_a' || $competitor->funding_stage === 'series_b') {
            $score += 15; $factors[] = 'Series A/B funded';
        } elseif ($competitor->funding_stage === 'seed') {
            $score += 5; $factors[] = 'Seed funded';
        }

        return ['score' => min($score, 100), 'weight' => 1.1, 'factors' => $factors];
    }

    /**
     * Calculate overall rankings across all competitors.
     */
    public function calculateRankings(): array
    {
        $categories = ['social_media', 'product', 'features', 'market_presence'];
        $competitors = Competitor::where('status', 'ACTIVE')->get();
        $results = [];

        foreach ($competitors as $competitor) {
            $totalScore = 0;
            $totalWeight = 0;
            $breakdown = [];

            foreach ($categories as $cat) {
                $catScore = CompetitorScore::where('competitor_id', $competitor->id)
                    ->where('category', $cat)
                    ->first();

                if ($catScore) {
                    $breakdown[$cat] = [
                        'score' => $catScore->score,
                        'weight' => $catScore->weight,
                    ];
                    $totalScore += $catScore->score * $catScore->weight;
                    $totalWeight += $catScore->weight;
                } else {
                    $breakdown[$cat] = ['score' => 0, 'weight' => 1.0];
                    $totalWeight += 1.0;
                }
            }

            $overallScore = $totalWeight > 0 ? round($totalScore / $totalWeight, 2) : 0;
            $tier = $this->determineTier($overallScore);

            CompetitorRanking::updateOrCreate(
                ['competitor_id' => $competitor->id],
                [
                    'overall_score' => $overallScore,
                    'category_breakdown' => $breakdown,
                    'tier' => $tier,
                    'calculated_at' => now(),
                ]
            );

            $results[$competitor->id] = [
                'competitor_id' => $competitor->id,
                'overall_score' => $overallScore,
                'tier' => $tier,
                'breakdown' => $breakdown,
            ];
        }

        // Sort by score and assign ranks
        $sorted = collect($results)->sortByDesc('overall_score')->values();
        $rank = 1;
        foreach ($sorted as $item) {
            CompetitorRanking::where('competitor_id', $item['competitor_id'])
                ->update(['overall_rank' => $rank++]);
        }

        return $results;
    }

    /**
     * Get the full ranking dashboard.
     */
    public function getRankingDashboard(): array
    {
        $rankings = CompetitorRanking::with('competitor:id,name,slug,logo,website,country')
            ->orderBy('overall_rank')
            ->get()
            ->map(fn($r) => [
                'rank' => $r->overall_rank,
                'competitor_id' => $r->competitor_id,
                'name' => $r->competitor?->name,
                'slug' => $r->competitor?->slug,
                'logo' => $r->competitor?->logo,
                'country' => $r->competitor?->country,
                'overall_score' => $r->overall_score,
                'tier' => $r->tier,
                'category_breakdown' => $r->category_breakdown,
                'calculated_at' => $r->calculated_at?->toIso8601String(),
            ]);

        $tierCounts = $rankings->groupBy('tier')->map->count();

        return [
            'rankings' => $rankings,
            'total_competitors' => $rankings->count(),
            'tier_distribution' => $tierCounts,
        ];
    }

    private function determineTier(float $score): string
    {
        if ($score >= 75) return 'leader';
        if ($score >= 55) return 'challenger';
        if ($score >= 35) return 'niche';
        return 'emerging';
    }
}
