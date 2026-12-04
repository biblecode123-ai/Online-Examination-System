<?php

namespace Tests\Unit\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateReferralLink;
use App\Services\Affiliate\ReferralService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReferralServiceTest extends TestCase
{
    use RefreshDatabase;

    protected ReferralService $referralService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->referralService = app(ReferralService::class);
    }

    /** @test */
    public function it_creates_a_referral_link()
    {
        $promoter = AffiliatePromoter::factory()->create();

        $link = $this->referralService->create($promoter->id, [
            'campaign' => 'summer2026',
            'utm_source' => 'facebook',
            'utm_medium' => 'social',
        ]);

        $this->assertDatabaseHas('affiliate_referral_links', [
            'id' => $link->id,
            'promoter_id' => $promoter->id,
        ]);

        $this->assertNotNull($link->code);
        $this->assertStringContainsString($promoter->referral_code, $link->url);
    }

    /** @test */
    public function it_finds_link_by_code()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $link = AffiliateReferralLink::factory()->create([
            'promoter_id' => $promoter->id,
            'code' => 'MYCODE123',
        ]);

        $found = $this->referralService->findByCode('MYCODE123');
        $this->assertEquals($link->id, $found->id);
    }

    /** @test */
    public function it_returns_null_for_invalid_code()
    {
        $found = $this->referralService->findByCode('INVALID');
        $this->assertNull($found);
    }

    /** @test */
    public function it_increments_click_count()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $link = AffiliateReferralLink::factory()->create([
            'promoter_id' => $promoter->id,
            'click_count' => 0,
        ]);

        $this->referralService->incrementClicks($link->id);

        $this->assertEquals(1, $link->fresh()->click_count);
    }
}
