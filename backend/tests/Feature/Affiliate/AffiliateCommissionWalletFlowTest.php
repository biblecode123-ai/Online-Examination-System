<?php

namespace Tests\Feature\Affiliate;

use App\Models\Affiliate\AffiliateAdRevenue;
use App\Models\Affiliate\AffiliateCommission;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliatePremiumCommission;
use App\Models\Affiliate\AffiliateSetting;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\SkipsOnSqliteForeignKeys;

class AffiliateCommissionWalletFlowTest extends TestCase
{
    use RefreshDatabase, SkipsOnSqliteForeignKeys {
        SkipsOnSqliteForeignKeys::refreshDatabase insteadof RefreshDatabase;
    }

    protected User $admin;
    protected AffiliatePromoter $promoter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->promoter = AffiliatePromoter::factory()->create();

        // Configure affiliate settings
        AffiliateSetting::create([
            'key' => 'premium_commission_rate',
            'value' => '10',
            'type' => 'float',
            'is_active' => true,
            'created_by' => 1,
        ]);
        AffiliateSetting::create([
            'key' => 'ad_commission_rate',
            'value' => '50',
            'type' => 'float',
            'is_active' => true,
            'created_by' => 1,
        ]);
        AffiliateSetting::create([
            'key' => 'holding_days',
            'value' => '30',
            'type' => 'integer',
            'is_active' => true,
            'created_by' => 1,
        ]);
    }

    /** @test */
    public function approving_commission_moves_pending_to_approved_in_wallet()
    {
        // Set initial pending balance
        $this->promoter->wallet->update([
            'pending_balance' => 100.00,
            'lifetime_earnings' => 100.00,
        ]);

        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad',
            'amount' => 60.00,
            'commission_rate' => 50,
            'currency' => 'ETB',
            'status' => 'pending',
            'description' => 'Test',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/approve");

        $response->assertStatus(200);
        $this->assertEquals('approved', $commission->fresh()->status);

        // Wallet: pending should decrease, approved should increase
        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(40.00, $wallet->pending_balance); // 100 - 60
        $this->assertEquals(60.00, $wallet->approved_balance); // 0 + 60
    }

    /** @test */
    public function marking_commission_paid_moves_approved_to_paid()
    {
        $this->promoter->wallet->update([
            'approved_balance' => 100.00,
            'lifetime_earnings' => 500.00,
        ]);

        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad',
            'amount' => 100.00,
            'commission_rate' => 50,
            'currency' => 'ETB',
            'status' => 'approved',
            'description' => 'Test',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/mark-paid", [
                'transaction_reference' => 'TXN-TEST-001',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('paid', $commission->fresh()->status);

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(0.00, $wallet->approved_balance); // 100 - 100
        $this->assertEquals(100.00, $wallet->paid_balance);   // 0 + 100
        $this->assertEquals(100.00, $wallet->lifetime_paid);
    }

    /** @test */
    public function rejecting_commission_deducts_pending_balance()
    {
        $this->promoter->wallet->update([
            'pending_balance' => 200.00,
            'lifetime_earnings' => 200.00,
        ]);

        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad',
            'amount' => 50.00,
            'commission_rate' => 50,
            'currency' => 'ETB',
            'status' => 'pending',
            'description' => 'Test',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/reject", [
                'reason' => 'Fraudulent activity detected',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('rejected', $commission->fresh()->status);

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(150.00, $wallet->pending_balance); // 200 - 50
    }

    /** @test */
    public function bonus_commission_immediately_adds_to_approved_balance()
    {
        $response = $this->actingAs($this->admin)
            ->postJson('/api/v1/admin/affiliate/commissions/bonus', [
                'promoter_id' => $this->promoter->id,
                'amount' => 250.00,
                'description' => 'Q1 Performance Bonus',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('affiliate_commissions', [
            'promoter_id' => $this->promoter->id,
            'type' => 'bonus',
            'amount' => 250.00,
            'status' => 'approved',
        ]);

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(250.00, $wallet->approved_balance);
        $this->assertEquals(250.00, $wallet->lifetime_earnings);
    }

    /** @test */
    public function premium_commission_creates_commission_and_updates_wallet()
    {
        $user = User::factory()->create();
        $payment = SubscriptionPayment::create([
            'user_id' => $user->id,
            'plan_id' => 1,
            'amount' => 500.00,
            'status' => 'approved',
        ]);

        $premiumCommission = AffiliatePremiumCommission::create([
            'user_id' => $user->id,
            'subscription_payment_id' => $payment->id,
            'promoter_id' => $this->promoter->id,
            'premium_amount' => 500.00,
            'commission_rate' => 10,
            'commission_amount' => 50.00,
            'status' => 'pending',
        ]);

        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'premium',
            'source_id' => $premiumCommission->id,
            'source_type' => 'App\Models\Affiliate\AffiliatePremiumCommission',
            'amount' => 50.00,
            'commission_rate' => 10,
            'currency' => 'ETB',
            'status' => 'pending',
            'description' => 'Premium commission',
        ]);

        // Wallet should have pending balance added
        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(50.00, $wallet->pending_balance);
        $this->assertEquals(50.00, $wallet->lifetime_earnings);

        // Now approve and mark as paid - full lifecycle
        $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/approve");

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(0.00, $wallet->pending_balance);
        $this->assertEquals(50.00, $wallet->approved_balance);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/mark-paid", [
                'transaction_reference' => 'TXN-PRM-001',
            ]);

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(0.00, $wallet->approved_balance);
        $this->assertEquals(50.00, $wallet->paid_balance);
        $this->assertEquals(50.00, $wallet->lifetime_paid);
    }

    /** @test */
    public function commission_lifecycle_from_ad_revenue()
    {
        $adRevenue = AffiliateAdRevenue::create([
            'user_id' => User::factory()->create()->id,
            'promoter_id' => $this->promoter->id,
            'revenue_date' => now()->subDay()->format('Y-m-d'),
            'page_views' => 1000,
            'rpm' => 2.50,
            'estimated_revenue' => 2.50,
            'commission_rate' => 50,
            'commission_amount' => 1.25,
        ]);

        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad',
            'source_id' => $adRevenue->id,
            'source_type' => 'App\Models\Affiliate\AffiliateAdRevenue',
            'amount' => 1.25,
            'commission_rate' => 50,
            'currency' => 'ETB',
            'status' => 'pending',
            'description' => 'Ad revenue commission',
        ]);

        // Verify pending balance created
        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(1.25, $wallet->pending_balance);

        // Full lifecycle: approve → mark paid
        $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/approve");

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(1.25, $wallet->approved_balance);

        $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/mark-paid", [
                'transaction_reference' => 'TXN-AD-001',
            ]);

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(1.25, $wallet->paid_balance);
    }

    /** @test */
    public function admin_can_filter_commissions_by_type()
    {
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 10, 'commission_rate' => 50, 'currency' => 'ETB',
            'status' => 'pending', 'description' => 'Ad',
        ]);
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'bonus', 'amount' => 20, 'commission_rate' => 100, 'currency' => 'ETB',
            'status' => 'approved', 'description' => 'Bonus',
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/affiliate/commissions?type=bonus');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'bonus');
    }

    /** @test */
    public function admin_can_filter_commissions_by_status()
    {
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 10, 'commission_rate' => 50, 'currency' => 'ETB',
            'status' => 'pending', 'description' => 'Pending',
        ]);
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'bonus', 'amount' => 20, 'commission_rate' => 100, 'currency' => 'ETB',
            'status' => 'approved', 'description' => 'Approved',
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/affiliate/commissions?status=approved');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'approved');
    }

    /** @test */
    public function promoter_can_view_commission_summary()
    {
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 100, 'commission_rate' => 50, 'currency' => 'ETB',
            'status' => 'approved', 'description' => 'Approved ad',
        ]);
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'bonus', 'amount' => 50, 'commission_rate' => 100, 'currency' => 'ETB',
            'status' => 'paid', 'description' => 'Paid bonus',
        ]);

        $studentUser = User::factory()->create(['role' => 'student']);
        $this->promoter->update(['user_id' => $studentUser->id]);

        $response = $this->actingAs($studentUser)
            ->getJson('/api/v1/affiliate/commissions/summary');

        $response->assertStatus(200);
    }
}
