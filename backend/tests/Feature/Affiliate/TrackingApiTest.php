<?php

namespace Tests\Feature\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateReferralLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackingApiTest extends TestCase
{
    use RefreshDatabase, \Tests\Traits\SkipsOnSqliteForeignKeys {
        \Tests\Traits\SkipsOnSqliteForeignKeys::refreshDatabase insteadof RefreshDatabase;
    }

    /** @test */
    public function it_tracks_a_click_with_valid_referral_code()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $link = AffiliateReferralLink::factory()->create([
            'promoter_id' => $promoter->id,
            'code' => 'TEST123',
        ]);

        $response = $this->postJson('/api/v1/affiliate/track-click', [
            'code' => 'TEST123',
            'ip_address' => '192.168.1.1',
            'user_agent' => 'Mozilla/5.0 Test',
            'landing_page' => '/register',
        ]);

        $response->assertStatus(200);
    }

    /** @test */
    public function it_tracks_click_without_referral_link()
    {
        $response = $this->postJson('/api/v1/affiliate/track-click', [
            'code' => 'INVALID-CODE',
            'ip_address' => '192.168.1.1',
        ]);

        $response->assertStatus(200);
    }

    /** @test */
    public function it_requires_code_for_tracking()
    {
        $response = $this->postJson('/api/v1/affiliate/track-click', []);

        $response->assertStatus(422);
    }
}
