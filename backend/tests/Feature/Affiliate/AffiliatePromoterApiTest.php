<?php

namespace Tests\Feature\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateReferralLink;
use App\Models\Affiliate\AffiliateWallet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\SkipsOnSqliteForeignKeys;

class AffiliatePromoterApiTest extends TestCase
{
    use RefreshDatabase, SkipsOnSqliteForeignKeys {
        SkipsOnSqliteForeignKeys::refreshDatabase insteadof RefreshDatabase;
    }

    protected User $user;
    protected AffiliatePromoter $promoter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['role' => 'student']);
        $this->promoter = AffiliatePromoter::factory()->create([
            'user_id' => $this->user->id,
        ]);
    }

    /** @test */
    public function promoter_can_view_dashboard()
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/promoter/affiliate/dashboard');

        $response->assertStatus(200);
    }

    /** @test */
    public function promoter_can_view_profile()
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/promoter/affiliate/profile');

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $this->promoter->id);
    }

    /** @test */
    public function promoter_can_update_profile()
    {
        $response = $this->actingAs($this->user)
            ->putJson('/api/v1/promoter/affiliate/profile', [
                'payment_email' => 'new@example.com',
                'payment_phone' => '+251911223344',
                'payment_method' => 'telebirr',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('new@example.com', $this->promoter->fresh()->payment_email);
    }

    /** @test */
    public function promoter_can_create_referral_links()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/promoter/affiliate/links', [
                'campaign' => 'summer2026',
                'utm_source' => 'facebook',
                'utm_medium' => 'social',
            ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['data' => ['id', 'code', 'url', 'campaign']]);
    }

    /** @test */
    public function promoter_can_list_referral_links()
    {
        AffiliateReferralLink::factory()->count(2)->create([
            'promoter_id' => $this->promoter->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/promoter/affiliate/links');

        $response->assertStatus(200)
            ->assertJsonCount(2, 'data');
    }

    /** @test */
    public function promoter_can_view_wallet()
    {
        // Add some balance to wallet
        $this->promoter->wallet->update([
            'pending_balance' => 150.00,
            'approved_balance' => 75.00,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/v1/promoter/affiliate/wallet');

        $response->assertStatus(200)
            ->assertJsonPath('data.pending_balance', 150.00)
            ->assertJsonPath('data.approved_balance', 75.00);
    }

    /** @test */
    public function promoter_can_request_withdrawal()
    {
        $this->promoter->wallet->update(['approved_balance' => 200.00]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/promoter/affiliate/withdrawals', [
                'amount' => 100.00,
                'payment_method' => 'telebirr',
                'payment_phone' => '+251911223344',
            ]);

        $response->assertStatus(201);
    }

    /** @test */
    public function promoter_cannot_request_withdrawal_below_minimum()
    {
        $this->promoter->wallet->update(['approved_balance' => 50.00]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/promoter/affiliate/withdrawals', [
                'amount' => 10.00,
                'payment_method' => 'telebirr',
            ]);

        $response->assertStatus(422);
    }

    /** @test */
    public function promoter_cannot_exceed_withdrawable_balance()
    {
        $this->promoter->wallet->update(['approved_balance' => 100.00]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/v1/promoter/affiliate/withdrawals', [
                'amount' => 500.00,
                'payment_method' => 'telebirr',
            ]);

        $response->assertStatus(422);
    }
}
