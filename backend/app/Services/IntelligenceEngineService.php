<?php

namespace App\Services;

use App\Models\Intelligence\AIInsight;
use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\IntelligenceAlert;
use App\Models\Intelligence\IntelligenceReport;
use App\Models\IntelligenceConnection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class IntelligenceEngineService
{
    protected function getClient(IntelligenceConnection $connection)
    {
        return Http::withToken($connection->api_token)
            ->baseUrl($connection->api_url . '/api/v1');
    }

    protected function getConnection()
    {
        return IntelligenceConnection::where('status', 'ACTIVE')->firstOrFail();
    }

    /**
     * Sync competitors from the external engine.
     * Expects API response: [{ id, name, slug, description, website, country, city, ... }]
     * Upserts by matching on external_id or slug.
     */
    public function syncCompetitors(): array
    {
        $result = ['synced' => 0, 'failed' => 0, 'errors' => []];

        try {
            $connection = $this->getConnection();
            $response = $this->getClient($connection)->get('/competitors');

            if (!$response->successful()) {
                Log::warning('Competitor sync failed: API returned ' . $response->status());
                $result['failed']++;
                return $result;
            }

            $items = $response->json();
            if (empty($items)) return $result;

            foreach ($items as $item) {
                try {
                    Competitor::updateOrCreate(
                        ['slug' => $item['slug'] ?? Str::slug($item['name'] ?? 'unknown')],
                        [
                            'name' => $item['name'] ?? 'Unknown',
                            'description' => $item['description'] ?? null,
                            'website' => $item['website'] ?? null,
                            'country' => $item['country'] ?? 'Unknown',
                            'city' => $item['city'] ?? null,
                            'business_model' => $item['business_model'] ?? null,
                            'company_size' => $item['company_size'] ?? null,
                            'status' => $item['status'] ?? 'ACTIVE',
                            'ai_discovered' => true,
                            'ai_confidence_score' => $item['confidence_score'] ?? $item['ai_confidence_score'] ?? 0,
                        ]
                    );
                    $result['synced']++;
                } catch (\Exception $e) {
                    $result['failed']++;
                    $result['errors'][] = ['item' => $item['name'] ?? 'unknown', 'error' => $e->getMessage()];
                }
            }

            Log::info('Competitor sync completed', ['synced' => $result['synced'], 'failed' => $result['failed']]);
        } catch (\Exception $e) {
            Log::error('Competitor sync failed', ['error' => $e->getMessage()]);
            $result['failed']++;
            $result['errors'][] = ['error' => $e->getMessage()];
        }

        return $result;
    }

    /**
     * Sync AI insights from the external engine.
     * Expects API response: [{ competitor_id, insight, category, confidence_score }]
     */
    public function syncInsights(): array
    {
        $result = ['synced' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

        try {
            $connection = $this->getConnection();
            $response = $this->getClient($connection)->get('/insights');

            if (!$response->successful()) {
                Log::warning('Insight sync failed: API returned ' . $response->status());
                $result['failed']++;
                return $result;
            }

            $items = $response->json();
            if (empty($items)) return $result;

            foreach ($items as $item) {
                try {
                    // Check for duplicate by insight text + competitor_id within 24h
                    $existing = AIInsight::where('competitor_id', $item['competitor_id'] ?? null)
                        ->where('insight', $item['insight'] ?? '')
                        ->where('created_at', '>=', now()->subDay())
                        ->exists();

                    if ($existing) {
                        $result['skipped']++;
                        continue;
                    }

                    AIInsight::create([
                        'competitor_id' => $item['competitor_id'] ?? null,
                        'insight' => $item['insight'] ?? '',
                        'category' => $item['category'] ?? $item['insight_type'] ?? 'General',
                        'confidence_score' => $item['confidence_score'] ?? $item['ai_confidence_score'] ?? null,
                        'ai_confidence_score' => $item['ai_confidence_score'] ?? $item['confidence_score'] ?? null,
                        'source' => $item['source'] ?? 'External Engine',
                    ]);
                    $result['synced']++;
                } catch (\Exception $e) {
                    $result['failed']++;
                    $result['errors'][] = ['error' => $e->getMessage()];
                }
            }

            Log::info('Insight sync completed', [
                'synced' => $result['synced'],
                'skipped' => $result['skipped'],
                'failed' => $result['failed'],
            ]);
        } catch (\Exception $e) {
            Log::error('Insight sync failed', ['error' => $e->getMessage()]);
            $result['failed']++;
            $result['errors'][] = ['error' => $e->getMessage()];
        }

        return $result;
    }

    /**
     * Sync reports from the external engine.
     * Expects API response: [{ title, summary, generated_at }]
     */
    public function syncReports(): array
    {
        $result = ['synced' => 0, 'failed' => 0, 'errors' => []];

        try {
            $connection = $this->getConnection();
            $response = $this->getClient($connection)->get('/reports');

            if (!$response->successful()) {
                Log::warning('Report sync failed: API returned ' . $response->status());
                $result['failed']++;
                return $result;
            }

            $items = $response->json();
            if (empty($items)) return $result;

            foreach ($items as $item) {
                try {
                    // Upsert by title to avoid duplicates on re-sync
                    // Note: title-based upsert may collide if two reports share a title (e.g. "Weekly Report").
                    // If collisions occur, add an external_id column to intelligence_reports for stable dedup.
                    IntelligenceReport::updateOrCreate(
                        ['title' => $item['title'] ?? 'Untitled Report'],
                        [
                            'summary' => $item['summary'] ?? '',
                            'generated_at' => $item['generated_at'] ?? $item['created_at'] ?? now(),
                        ]
                    );
                    $result['synced']++;
                } catch (\Exception $e) {
                    $result['failed']++;
                    $result['errors'][] = ['error' => $e->getMessage()];
                }
            }

            Log::info('Report sync completed', ['synced' => $result['synced'], 'failed' => $result['failed']]);
        } catch (\Exception $e) {
            Log::error('Report sync failed', ['error' => $e->getMessage()]);
            $result['failed']++;
            $result['errors'][] = ['error' => $e->getMessage()];
        }

        return $result;
    }

    /**
     * Sync alerts from the external engine.
     * Expects API response: [{ message, severity, category }]
     */
    public function syncAlerts(): array
    {
        $result = ['synced' => 0, 'failed' => 0, 'errors' => []];

        try {
            $connection = $this->getConnection();
            $response = $this->getClient($connection)->get('/alerts');

            if (!$response->successful()) {
                Log::warning('Alert sync failed: API returned ' . $response->status());
                $result['failed']++;
                return $result;
            }

            $items = $response->json();
            if (empty($items)) return $result;

            foreach ($items as $item) {
                try {
                    // Deduplicate by message within 24h
                    $existing = IntelligenceAlert::where('message', $item['message'] ?? '')
                        ->where('created_at', '>=', now()->subDay())
                        ->exists();

                    if ($existing) {
                        continue;
                    }

                    IntelligenceAlert::create([
                        'message' => $item['message'] ?? '',
                        'severity' => $item['severity'] ?? 'medium',
                        'category' => $item['category'] ?? 'general',
                        'competitor_id' => $item['competitor_id'] ?? null,
                        'is_read' => false,
                    ]);
                    $result['synced']++;
                } catch (\Exception $e) {
                    $result['failed']++;
                    $result['errors'][] = ['error' => $e->getMessage()];
                }
            }

            Log::info('Alert sync completed', ['synced' => $result['synced'], 'failed' => $result['failed']]);
        } catch (\Exception $e) {
            Log::error('Alert sync failed', ['error' => $e->getMessage()]);
            $result['failed']++;
            $result['errors'][] = ['error' => $e->getMessage()];
        }

        return $result;
    }

    public function triggerCrawler($competitorId)
    {
        $connection = $this->getConnection();
        $response = $this->getClient($connection)->post('/crawl/website', [
            'competitor_id' => $competitorId
        ]);

        return $response->successful();
    }
}
