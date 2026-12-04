<?php

namespace App\Services\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorProduct;
use App\Models\Intelligence\CompetitorSocialAccount;
use App\Models\Intelligence\RevenueEstimate;

class RevenueIntelligenceService
{
    /**
     * Generate AI-based revenue estimate for a competitor.
     * Uses available signals: social followers, products, market presence.
     */
    public function estimateRevenue(int $competitorId): RevenueEstimate
    {
        $competitor = Competitor::with(['products', 'socialAccounts'])->findOrFail($competitorId);

        $basisFactors = [];
        $baseEstimate = 0;

        // Factor 1: Social media presence
        $totalFollowers = $competitor->socialAccounts->sum('followers');
        if ($totalFollowers > 1000000) {
            $baseEstimate += 5000000; // $5M annual from 1M+ followers
            $basisFactors[] = '1M+ social followers indicating strong brand';
        } elseif ($totalFollowers > 100000) {
            $baseEstimate += 1000000;
            $basisFactors[] = '100K+ social followers';
        } elseif ($totalFollowers > 0) {
            $baseEstimate += 200000;
            $basisFactors[] = 'Active social presence';
        }

        // Factor 2: Product count
        $productCount = $competitor->products->count();
        $baseEstimate += $productCount * 150000;
        if ($productCount > 0) $basisFactors[] = "{$productCount} products/services offered";

        // Factor 3: Company size
        $companySizeMultiplier = match ($competitor->company_size) {
            'enterprise' => 5.0,
            'mid' => 2.0,
            'startup' => 0.8,
            default => 1.0,
        };
        $baseEstimate *= $companySizeMultiplier;
        if ($competitor->company_size) $basisFactors[] = "{$competitor->company_size}-size company";

        // Factor 4: Funding
        if ($competitor->total_funding > 0) {
            $baseEstimate = max($baseEstimate, $competitor->total_funding * 1.5);
            $basisFactors[] = "Total funding: \${$competitor->total_funding}";
        }

        // Factor 5: Market presence
        if ($competitor->website) $basisFactors[] = 'Has active website';
        if (in_array($competitor->funding_stage, ['series_c', 'series_d', 'series_b'])) {
            $baseEstimate *= 2;
            $basisFactors[] = "{$competitor->funding_stage} funding stage";
        }

        // Calculate confidence based on data available
        $signalCount = count($basisFactors);
        $confidence = min(0.95, 0.30 + ($signalCount * 0.10));

        $estimatedMid = round($baseEstimate, 2);
        $estimatedMin = round($baseEstimate * 0.6, 2);
        $estimatedMax = round($baseEstimate * 1.5, 2);

        return RevenueEstimate::updateOrCreate(
            ['competitor_id' => $competitorId],
            [
                'estimated_min' => $estimatedMin,
                'estimated_max' => $estimatedMax,
                'estimated_mid' => $estimatedMid,
                'currency' => 'USD',
                'confidence_score' => $confidence,
                'reasoning' => 'Estimated based on: ' . implode(', ', $basisFactors) . '. This is an AI estimate, not actual revenue data.',
                'source_type' => 'ai_estimate',
                'basis_factors' => $basisFactors,
                'estimated_at' => now(),
            ]
        );
    }

    /**
     * Get revenue estimates for all competitors with data.
     */
    public function getAllEstimates(): array
    {
        $estimates = RevenueEstimate::with('competitor:id,name,slug,website')
            ->latest('estimated_at')
            ->get()
            ->map(fn($e) => [
                'competitor_id' => $e->competitor_id,
                'name' => $e->competitor?->name,
                'slug' => $e->competitor?->slug,
                'estimated_min' => $e->estimated_min,
                'estimated_max' => $e->estimated_max,
                'estimated_mid' => $e->estimated_mid,
                'currency' => $e->currency,
                'confidence_score' => $e->confidence_score,
                'reasoning' => $e->reasoning,
                'basis_factors' => $e->basis_factors,
                'estimated_at' => $e->estimated_at?->toIso8601String(),
                'source_type' => $e->source_type,
            ]);

        return [
            'estimates' => $estimates,
            'total' => $estimates->count(),
            'total_estimated_revenue' => $estimates->sum('estimated_mid'),
            'disclaimer' => 'All revenue figures are AI-generated estimates based on public signals. Not actual financial data.',
        ];
    }
}
