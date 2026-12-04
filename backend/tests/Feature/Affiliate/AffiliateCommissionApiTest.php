<?php

namespace Tests\Feature\Affiliate;

use App\Models\Affiliate\AffiliateCommission;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\SkipsOnSqliteForeignKeys;

class AffiliateCommissionApiTest extends TestCase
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
    }

    /** @test */
    public function admin_can_list_commissions()
    {
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad',
            'amount' => 50.00,
            'commission_rate' => 50,
            'currency' => 'ETB',
            'status' => 'pending',
            'description' => 'Test commission',
        ]);

        $response = $this->actingAs($this->admin)
            ->getJson('/api/v1/admin/affiliate/commissions');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data');
    }

    /** @test */
    public function admin_can_approve_commission()
    {
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad',
            'amount' => 50.00,
            'commission_rate' => 50,
            'currency' => 'ETB',
            'status' => 'pending',
            'description' => 'Test commission',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/approve");

        $response->assertStatus(200);
        $this->assertEquals('approved', $commission->fresh()->status);
    }

    /** @test */
    public function admin_can_reject_commission()
    {
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad',
            'amount' => 50.00,
            'commission_rate' => 50,
            'currency' => 'ETB',
            'status' => 'pending',
            'description' => 'Test commission',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/reject", [
                'reason' => 'Duplicate entry',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('rejected', $commission->fresh()->status);
    }

    /** @test */
    public function admin_can_mark_commission_as_paid()
    {
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad',
            'amount' => 50.00,
            'commission_rate' => 50,
            'currency' => 'ETB',
            'status' => 'approved',
            'description' => 'Test commission',
        ]);

        $response = $this->actingAs($this->admin)
            ->postJson("/api/v1/admin/affiliate/commissions/{$commission->id}/mark-paid", [
                'transaction_reference' => 'TXN-12345',
            ]);

        $response->assertStatus(200);
        $this->assertEquals('paid', $commission->fresh()->status);
    }

    /** @test */
    public function admin_can_create_bonus_commission()
    {
        $response = $this->actingAs($this->admin)
            ->postJson('/api/v1/admin/affiliate/commissions/bonus', [
                'promoter_id' => $this->promoter->id,
                'amount' => 100.00,
                'description' => 'Performance bonus',
            ]);

        $response->assertStatus(201);
        $this->assertDatabaseHas('affiliate_commissions', [
            'promoter_id' => $this->promoter->id,
            'type' => 'bonus',
            'amount' => 100.00,
        ]);
    }
}
