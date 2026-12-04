<?php

namespace Tests\Unit\Affiliate;

use App\Models\Affiliate\AffiliateCommission;
use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateSetting;
use App\Models\User;
use App\Services\Affiliate\CommissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommissionServiceTest extends TestCase
{
    use RefreshDatabase;

    protected CommissionService $commissionService;
    protected AffiliatePromoter $promoter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->commissionService = app(CommissionService::class);
        $this->promoter = AffiliatePromoter::factory()->create();

        AffiliateSetting::create([
            'key' => 'holding_days', 'value' => '30', 'type' => 'integer',
            'is_active' => true, 'created_by' => 1,
        ]);
    }

    /** @test */
    public function it_releases_commissions_past_holding_period()
    {
        // Create commission from 31 days ago (past the 30-day holding period)
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 50.00, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending',
            'description' => 'Old commission',
            'created_at' => now()->subDays(31),
        ]);

        $count = $this->commissionService->releasePending();

        $this->assertEquals(1, $count);
        $this->assertEquals('approved', $commission->fresh()->status);
        $this->assertNotNull($commission->fresh()->approved_at);
    }

    /** @test */
    public function it_does_not_release_recent_commissions()
    {
        // Create commission from today (within holding period)
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 50.00, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending',
            'description' => 'Recent commission',
            'created_at' => now(),
        ]);

        $count = $this->commissionService->releasePending();

        $this->assertEquals(0, $count);
        $this->assertEquals('pending', $commission->fresh()->status);
    }

    /** @test */
    public function it_releases_only_pending_commissions()
    {
        // Create one old pending (should release)
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 100, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending',
            'description' => 'Old pending',
            'created_at' => now()->subDays(31),
        ]);

        // Create old approved (should NOT change)
        $approved = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 200, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'approved',
            'description' => 'Old approved',
            'created_at' => now()->subDays(31),
        ]);

        $count = $this->commissionService->releasePending();

        $this->assertEquals(1, $count);
        $this->assertEquals('approved', $approved->fresh()->status); // Unchanged
    }

    /** @test */
    public function it_uses_settings_for_holding_days()
    {
        // Change holding days to 7
        AffiliateSetting::where('key', 'holding_days')->update(['value' => '7']);
        app(\App\Services\Affiliate\SettingsService::class)->clearCache();

        // Commission from 10 days ago
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 75.00, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending',
            'description' => '10 day old commission',
            'created_at' => now()->subDays(10),
        ]);

        $count = $this->commissionService->releasePending();

        $this->assertEquals(1, $count);
        $this->assertEquals('approved', $commission->fresh()->status);
    }

    /** @test */
    public function approve_commission_records_admin_and_timestamp()
    {
        $admin = User::factory()->create();
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 100.00, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending', 'description' => 'Test',
        ]);

        $this->commissionService->approve($commission->id, $admin->id);

        $commission->refresh();
        $this->assertEquals('approved', $commission->status);
        $this->assertEquals($admin->id, $commission->approved_by);
        $this->assertNotNull($commission->approved_at);
    }

    /** @test */
    public function reject_commission_records_notes()
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 50.00, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending', 'description' => 'Test',
        ]);

        $this->commissionService->reject($commission->id, 'Fraudulent activity', $admin->id);

        $commission->refresh();
        $this->assertEquals('rejected', $commission->status);
        $this->assertEquals('Fraudulent activity', $commission->admin_notes);
    }

    /** @test */
    public function mark_as_paid_records_transaction_reference()
    {
        $commission = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 100.00, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'approved', 'description' => 'Test',
        ]);

        $this->commissionService->markAsPaid($commission->id, 'TXN-REF-001');

        $commission->refresh();
        $this->assertEquals('paid', $commission->status);
        $this->assertEquals('TXN-REF-001', $commission->transaction_reference);
        $this->assertNotNull($commission->paid_at);
    }

    /** @test */
    public function promoter_can_filter_commissions_by_type_and_status()
    {
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 30, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending', 'description' => 'Ad 1',
        ]);
        AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'bonus', 'amount' => 50, 'commission_rate' => 100,
            'currency' => 'ETB', 'status' => 'approved', 'description' => 'Bonus 1',
        ]);

        $results = $this->commissionService->getByPromoter(
            $this->promoter->id,
            ['type' => 'bonus', 'status' => 'approved']
        );

        $this->assertEquals(1, $results->total());
        $this->assertEquals('bonus', $results->first()->type);
    }

    /** @test */
    public function it_handles_multiple_wallet_movements()
    {
        // Simulate full lifecycle: pending → approved → paid with wallet tracking
        $this->promoter->wallet->update(['pending_balance' => 100, 'lifetime_earnings' => 100]);

        $commission1 = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 40.00, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending', 'description' => 'Ad 1',
        ]);
        $commission2 = AffiliateCommission::create([
            'promoter_id' => $this->promoter->id,
            'type' => 'ad', 'amount' => 60.00, 'commission_rate' => 50,
            'currency' => 'ETB', 'status' => 'pending', 'description' => 'Ad 2',
        ]);

        // Approve both
        $this->commissionService->approve($commission1->id, 1);
        $this->commissionService->approve($commission2->id, 1);

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(0, $wallet->pending_balance);
        $this->assertEquals(100, $wallet->approved_balance);

        // Pay first one
        $this->commissionService->markAsPaid($commission1->id, 'TXN-1');

        $wallet = $this->promoter->wallet->fresh();
        $this->assertEquals(60, $wallet->approved_balance);
        $this->assertEquals(40, $wallet->paid_balance);
        $this->assertEquals(40, $wallet->lifetime_paid);
    }
}
