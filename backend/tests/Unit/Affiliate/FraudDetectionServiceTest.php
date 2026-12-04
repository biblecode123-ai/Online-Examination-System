<?php

namespace Tests\Unit\Affiliate;

use App\Models\Affiliate\AffiliateClick;
use App\Models\Affiliate\AffiliateFraudLog;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateUserAttribution;
use App\Models\User;
use App\Services\Affiliate\FraudDetectionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FraudDetectionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected FraudDetectionService $fraudService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fraudService = app(FraudDetectionService::class);
    }

    /** @test */
    public function it_detects_self_referral()
    {
        $user = User::factory()->create();
        $promoter = AffiliatePromoter::factory()->create(['user_id' => $user->id]);

        // Create attribution where the user is the promoter themselves
        AffiliateUserAttribution::create([
            'promoter_id' => $promoter->id,
            'user_id' => $user->id,
            'attribution_model' => 'first_click',
            'attributed_at' => now(),
        ]);

        $results = $this->fraudService->scan();

        $this->assertGreaterThanOrEqual(1, $results['self_referral']);
        $this->assertGreaterThanOrEqual(1, $results['total']);

        $this->assertDatabaseHas('affiliate_fraud_logs', [
            'type' => 'self_referral',
            'severity' => 'critical',
            'risk_score' => 100,
        ]);
    }

    /** @test */
    public function it_detects_duplicate_ip_attributions()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $ip = '192.168.1.100';

        // Create 4 attributions with the same IP (threshold is 3)
        for ($i = 0; $i < 4; $i++) {
            $user = User::factory()->create();
            AffiliateUserAttribution::create([
                'promoter_id' => $promoter->id,
                'user_id' => $user->id,
                'attribution_model' => 'first_click',
                'attributed_at' => now()->subHours($i),
                'attribution_data' => ['ip' => $ip],
            ]);
        }

        $results = $this->fraudService->scan();

        $this->assertGreaterThanOrEqual(1, $results['duplicate_ip']);

        $this->assertDatabaseHas('affiliate_fraud_logs', [
            'type' => 'duplicate_ip',
            'severity' => 'medium',
        ]);
    }

    /** @test */
    public function it_ignores_localhost_ip_in_duplicate_check()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $ip = '127.0.0.1';

        for ($i = 0; $i < 5; $i++) {
            $user = User::factory()->create();
            AffiliateUserAttribution::create([
                'promoter_id' => $promoter->id,
                'user_id' => $user->id,
                'attribution_model' => 'first_click',
                'attributed_at' => now(),
                'attribution_data' => ['ip' => $ip],
            ]);
        }

        $results = $this->fraudService->scan();

        // Localhost should be ignored, so no duplicate_ip fraud logs
        $this->assertEquals(0, $results['duplicate_ip']);
    }

    /** @test */
    public function it_detects_rapid_registration()
    {
        $promoter = AffiliatePromoter::factory()->create();

        // Create 6 rapid attributions for the same promoter (threshold is 5)
        for ($i = 0; $i < 6; $i++) {
            $user = User::factory()->create();
            AffiliateUserAttribution::create([
                'promoter_id' => $promoter->id,
                'user_id' => $user->id,
                'attribution_model' => 'first_click',
                'attributed_at' => now()->subMinutes($i),
            ]);
        }

        $results = $this->fraudService->scan();

        $this->assertGreaterThanOrEqual(1, $results['rapid_registration']);

        $this->assertDatabaseHas('affiliate_fraud_logs', [
            'type' => 'rapid_registration',
            'severity' => 'high',
        ]);
    }

    /** @test */
    public function it_scores_clicks_with_high_ip_frequency()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $linkId = \App\Models\Affiliate\AffiliateReferralLink::factory()
            ->create(['promoter_id' => $promoter->id])->id;

        // Create 15 clicks from the same IP in the last hour
        for ($i = 0; $i < 15; $i++) {
            AffiliateClick::create([
                'referral_link_id' => $linkId,
                'promoter_id' => $promoter->id,
                'ip_address' => '203.0.113.50',
                'user_agent' => 'Mozilla/5.0',
                'clicked_at' => now()->subMinutes($i),
            ]);
        }

        $latestClick = AffiliateClick::latest()->first();

        $riskScore = $this->fraudService->evaluateClick($latestClick);

        // Should be at least 30 for high IP frequency
        $this->assertGreaterThanOrEqual(30, $riskScore);
    }

    /** @test */
    public function it_scores_clicks_without_referrer()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $linkId = \App\Models\Affiliate\AffiliateReferralLink::factory()
            ->create(['promoter_id' => $promoter->id])->id;

        $click = AffiliateClick::create([
            'referral_link_id' => $linkId,
            'promoter_id' => $promoter->id,
            'ip_address' => '10.0.0.1',
            'user_agent' => 'Mozilla/5.0',
            'referrer_url' => null,
            'clicked_at' => now(),
        ]);

        $riskScore = $this->fraudService->evaluateClick($click);

        // No referrer adds 10 points
        $this->assertGreaterThanOrEqual(10, $riskScore);
    }

    /** @test */
    public function it_does_not_exceed_maximum_risk_score()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $linkId = \App\Models\Affiliate\AffiliateReferralLink::factory()
            ->create(['promoter_id' => $promoter->id])->id;

        // Create many clicks from the same IP to max out risk
        for ($i = 0; $i < 20; $i++) {
            AffiliateClick::create([
                'referral_link_id' => $linkId,
                'promoter_id' => $promoter->id,
                'ip_address' => '10.0.0.1',
                'referrer_url' => null,
                'clicked_at' => now()->subMinutes($i),
            ]);
        }

        $click = AffiliateClick::latest()->first();
        $riskScore = $this->fraudService->evaluateClick($click);

        // Risk score should never exceed 100
        $this->assertLessThanOrEqual(100, $riskScore);
    }

    /** @test */
    public function it_creates_fraud_log_with_correct_structure()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $user = User::factory()->create();

        // Create a self-referral to trigger fraud logging
        AffiliateUserAttribution::create([
            'promoter_id' => $promoter->id,
            'user_id' => $user->id,
            'attribution_model' => 'first_click',
            'attributed_at' => now(),
        ]);
        $promoter->update(['user_id' => $user->id]);

        $this->fraudService->scan();

        $log = AffiliateFraudLog::latest()->first();
        $this->assertNotNull($log);
        $this->assertEquals('open', $log->status);
        $this->assertNotNull($log->type);
        $this->assertNotNull($log->risk_score);
    }

    /** @test */
    public function it_returns_scan_result_counts()
    {
        $results = $this->fraudService->scan();

        $this->assertArrayHasKey('duplicate_ip', $results);
        $this->assertArrayHasKey('self_referral', $results);
        $this->assertArrayHasKey('rapid_registration', $results);
        $this->assertArrayHasKey('total', $results);
        $this->assertEquals(0, $results['total']);
    }

    /** @test */
    public function admin_can_resolve_fraud_log()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $log = AffiliateFraudLog::create([
            'promoter_id' => $promoter->id,
            'type' => 'duplicate_ip',
            'severity' => 'medium',
            'risk_score' => 50,
            'evidence' => ['ip' => '10.0.0.1'],
            'status' => 'open',
        ]);

        $response = $this->actingAs($admin)
            ->postJson("/api/v1/admin/affiliate/fraud-logs/{$log->id}/resolve", [
                'resolution_notes' => 'Reviewed and confirmed false positive',
                'status' => 'false_positive',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('false_positive', $log->fresh()->status);
        $this->assertNotNull($log->fresh()->resolved_at);
    }

    /** @test */
    public function admin_can_filter_fraud_logs_by_status()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        AffiliateFraudLog::create([
            'promoter_id' => $promoter->id,
            'type' => 'duplicate_ip', 'severity' => 'high', 'risk_score' => 50,
            'status' => 'open',
        ]);
        AffiliateFraudLog::create([
            'promoter_id' => $promoter->id,
            'type' => 'self_referral', 'severity' => 'critical', 'risk_score' => 100,
            'status' => 'resolved',
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/affiliate/fraud-logs?status=open');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function admin_can_filter_fraud_logs_by_severity()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        AffiliateFraudLog::create([
            'promoter_id' => $promoter->id,
            'type' => 'duplicate_ip', 'severity' => 'high', 'risk_score' => 50,
            'status' => 'open',
        ]);
        AffiliateFraudLog::create([
            'promoter_id' => $promoter->id,
            'type' => 'self_referral', 'severity' => 'critical', 'risk_score' => 100,
            'status' => 'open',
        ]);

        $response = $this->actingAs($admin)
            ->getJson('/api/v1/admin/affiliate/fraud-logs?severity=critical');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }
}
