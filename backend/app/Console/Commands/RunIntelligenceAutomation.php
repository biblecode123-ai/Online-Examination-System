<?php

namespace App\Console\Commands;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorSocialAccount;
use App\Models\Intelligence\SocialMetric;
use App\Services\Intelligence\CompetitorScoringService;
use App\Services\Intelligence\GrowthTrackingService;
use App\Services\Intelligence\RevenueIntelligenceService;
use Illuminate\Console\Command;

class RunIntelligenceAutomation extends Command
{
    protected $signature = 'intelligence:automate
        {--action=all : Action to run: scores, growth, revenue, summary, all}
        {--period=monthly : Period for growth calculation: weekly, monthly, quarterly, yearly}
        {--competitor= : Specific competitor ID to process}';

    protected $description = 'Automate intelligence tasks: calculate scores, track growth, estimate revenue';

    public function handle(
        GrowthTrackingService $growthService,
        CompetitorScoringService $scoringService,
        RevenueIntelligenceService $revenueService
    ): int {
        $action = $this->option('action');
        $period = $this->option('period');
        $specificCompetitor = $this->option('competitor');

        $competitors = $specificCompetitor
            ? Competitor::where('id', $specificCompetitor)->where('status', 'ACTIVE')->get()
            : Competitor::where('status', 'ACTIVE')->get();

        if ($competitors->isEmpty()) {
            $this->warn('No active competitors found.');
            return 0;
        }

        $this->info("Processing {$competitors->count()} competitors...");

        if ($action === 'all' || $action === 'scores') {
            $this->runScores($scoringService);
        }

        if ($action === 'all' || $action === 'growth') {
            $this->runGrowth($growthService, $competitors, $period);
        }

        if ($action === 'all' || $action === 'revenue') {
            $this->runRevenue($revenueService, $competitors);
        }

        if ($action === 'summary') {
            $this->info('Summary action requires AI analysis. Use the API endpoint /api/v1/ai-analysis/weekly-summary');
        }

        $this->info('Intelligence automation completed.');
        return 0;
    }

    private function runScores(CompetitorScoringService $scoringService): void
    {
        $this->info('Calculating scores and rankings...');
        $results = $scoringService->calculateAllScores();
        $this->info("Scores calculated for " . count($results) . " competitors.");
        $this->info('Rankings updated.');
    }

    private function runGrowth(GrowthTrackingService $growthService, iterable $competitors, string $period): void
    {
        $this->info("Tracking growth metrics ({$period})...");
        $count = 0;

        foreach ($competitors as $competitor) {
            $accounts = CompetitorSocialAccount::where('competitor_id', $competitor->id)->get();
            foreach ($accounts as $account) {
                try {
                    $growthService->calculateSocialGrowth($account->id, $period);
                    $count++;
                } catch (\Exception $e) {
                    $this->warn("Failed to track growth for account #{$account->id}: {$e->getMessage()}");
                }
            }
        }

        $this->info("Growth metrics tracked for {$count} social accounts.");
    }

    private function runRevenue(RevenueIntelligenceService $revenueService, iterable $competitors): void
    {
        $this->info('Estimating revenue...');
        $count = 0;

        foreach ($competitors as $competitor) {
            try {
                $revenueService->estimateRevenue($competitor->id);
                $count++;
            } catch (\Exception $e) {
                $this->warn("Failed to estimate revenue for #{$competitor->id}: {$e->getMessage()}");
            }
        }

        $this->info("Revenue estimated for {$count} competitors.");
    }
}
