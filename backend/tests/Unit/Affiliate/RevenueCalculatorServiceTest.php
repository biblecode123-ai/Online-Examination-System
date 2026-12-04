<?php

namespace Tests\Unit\Affiliate;

use App\Models\Affiliate\AffiliateAdRevenue;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateSetting;
use App\Models\Affiliate\AffiliateUserEngagement;
use App\Models\Affiliate\AffiliateCommission;
use App\Models\User;
use App\Services\Affiliate\RevenueCalculatorService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RevenueCalculatorServiceTest extends TestCase
{
    use RefreshDatabase;

    protected RevenueCalculatorService $revenueService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->revenueService = app(RevenueCalculatorService::class);

        // Configure settings
        AffiliateSetting::create([
            'key' => 'rpm', 'value' => '2.50', 'type' => 'float',
            'is_active' => true, 'created_by' => 1,
        ]);
        AffiliateSetting::create([
            'key' => 'ad_commission_rate', 'value' => '50', 'type' => 'float',
            'is_active' => true, 'created_by' => 1,
        ]);
        AffiliateSetting::create([
            'key' => 'minimum_page_views', 'value' => '100', 'type' => 'integer',
            'is_active' => true, 'created_by' => 1,
        ]);
    }

    /** @test */
    public function it_calculates_daily_ad_revenue_from_engagement()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $user = User::factory()->create();

        // Create engagement with 1000 page views
        AffiliateUserEngagement::create([
            'promoter_id' => $promoter->id,
            'user_id' => $user->id,
            'engagement_date' => Carbon::yesterday()->format('Y-m-d'),
            'page_views' => 1000,
            'study_minutes' => 60,
            'sessions' => 3,
            'engagement_score' => 75.5,
        ]);

        $results = $this->revenueService->calculateDaily();

        // Formula: 1000 × (2.50 / 1000) = 2.50 estimated revenue
        // Commission: 2.50 × (50 / 100) = 1.25
        $this->assertEquals(1, $results['calculated']);
        $this->assertEquals(0, $results['errors']);

        $this->assertDatabaseHas('affiliate_ad_revenues', [
            'promoter_id' => $promoter->id,
            'user_id' => $user->id,
            'page_views' => 1000,
            'rpm' => 2.50,
            'estimated_revenue' => 2.50,
            'commission_rate' => 50,
            'commission_amount' => 1.25,
        ]);

        // Commission should be created automatically
        $this->assertDatabaseHas('affiliate_commissions', [
            'promoter_id' => $promoter->id,
            'type' => 'ad',
            'amount' => 1.25,
            'status' => 'pending',
        ]);
    }

    /** @test */
    public function it_skips_engagements_below_minimum_page_views()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $user = User::factory()->create();

        // Create engagement with only 50 page views (below minimum of 100)
        AffiliateUserEngagement::create([
            'promoter_id' => $promoter->id,
            'user_id' => $user->id,
            'engagement_date' => Carbon::yesterday()->format('Y-m-d'),
            'page_views' => 50,
            'study_minutes' => 30,
            'sessions' => 1,
            'engagement_score' => 20,
        ]);

        $results = $this->revenueService->calculateDaily();

        $this->assertEquals(0, $results['calculated']);
        $this->assertDatabaseCount('affiliate_ad_revenues', 0);
    }

    /** @test */
    public function it_calculates_revenue_for_specific_date()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $user = User::factory()->create();
        $specificDate = Carbon::parse('2026-06-15');

        AffiliateUserEngagement::create([
            'promoter_id' => $promoter->id,
            'user_id' => $user->id,
            'engagement_date' => $specificDate->format('Y-m-d'),
            'page_views' => 500,
            'study_minutes' => 30,
            'sessions' => 2,
            'engagement_score' => 50,
        ]);

        $results = $this->revenueService->calculateDaily($specificDate);

        $this->assertEquals(1, $results['calculated']);

        // Formula: 500 × (2.50 / 1000) = 1.25 estimated revenue
        // Commission: 1.25 × 50% = 0.63 (rounded)
        $this->assertDatabaseHas('affiliate_ad_revenues', [
            'promoter_id' => $promoter->id,
            'revenue_date' => $specificDate->format('Y-m-d'),
            'page_views' => 500,
        ]);
    }

    /** @test */
    public function it_handles_multiple_engagements_for_different_promoters()
    {
        $promoter1 = AffiliatePromoter::factory()->create();
        $promoter2 = AffiliatePromoter::factory()->create();
        $user = User::factory()->create();

        AffiliateUserEngagement::create([
            'promoter_id' => $promoter1->id, 'user_id' => $user->id,
            'engagement_date' => Carbon::yesterday()->format('Y-m-d'),
            'page_views' => 2000, 'study_minutes' => 60, 'sessions' => 5,
            'engagement_score' => 80,
        ]);
        AffiliateUserEngagement::create([
            'promoter_id' => $promoter2->id, 'user_id' => $user->id,
            'engagement_date' => Carbon::yesterday()->format('Y-m-d'),
            'page_views' => 1500, 'study_minutes' => 45, 'sessions' => 3,
            'engagement_score' => 70,
        ]);

        $results = $this->revenueService->calculateDaily();

        $this->assertEquals(2, $results['calculated']);
        $this->assertEquals(0, $results['errors']);
    }

    /** @test */
    public function it_handles_engagements_with_zero_page_views()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $user = User::factory()->create();

        AffiliateUserEngagement::create([
            'promoter_id' => $promoter->id, 'user_id' => $user->id,
            'engagement_date' => Carbon::yesterday()->format('Y-m-d'),
            'page_views' => 0, 'study_minutes' => 0, 'sessions' => 0,
            'engagement_score' => 0,
        ]);

        $results = $this->revenueService->calculateDaily();

        // 0 < 100 minimum, so skipped
        $this->assertEquals(0, $results['calculated']);
    }

    /** @test */
    public function it_uses_settings_for_rpm_and_commission_rate()
    {
        // Update RPM to 5.00 and commission to 25%
        AffiliateSetting::where('key', 'rpm')->update(['value' => '5.00']);
        AffiliateSetting::where('key', 'ad_commission_rate')->update(['value' => '25']);

        // Clear cache to pick up new values
        app(\App\Services\Affiliate\SettingsService::class)->clearCache();

        $promoter = AffiliatePromoter::factory()->create();
        $user = User::factory()->create();

        AffiliateUserEngagement::create([
            'promoter_id' => $promoter->id, 'user_id' => $user->id,
            'engagement_date' => Carbon::yesterday()->format('Y-m-d'),
            'page_views' => 1000, 'study_minutes' => 30, 'sessions' => 2,
            'engagement_score' => 60,
        ]);

        $this->revenueService->calculateDaily();

        // Formula: 1000 × (5.00 / 1000) = 5.00 estimated revenue
        // Commission: 5.00 × 25% = 1.25
        $this->assertDatabaseHas('affiliate_ad_revenues', [
            'rpm' => 5.00,
            'estimated_revenue' => 5.00,
            'commission_rate' => 25,
            'commission_amount' => 1.25,
        ]);
    }

    /** @test */
    public function it_creates_commission_with_correct_wallet_impact()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $user = User::factory()->create();

        AffiliateUserEngagement::create([
            'promoter_id' => $promoter->id, 'user_id' => $user->id,
            'engagement_date' => Carbon::yesterday()->format('Y-m-d'),
            'page_views' => 1000, 'study_minutes' => 60, 'sessions' => 3,
            'engagement_score' => 75,
        ]);

        $this->revenueService->calculateDaily();

        // Commission should add pending balance to wallet
        $wallet = $promoter->wallet->fresh();
        $this->assertEquals(1.25, $wallet->pending_balance);
        $this->assertEquals(1.25, $wallet->lifetime_earnings);
    }
}
