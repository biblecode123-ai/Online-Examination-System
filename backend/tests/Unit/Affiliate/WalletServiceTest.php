<?php

namespace Tests\Unit\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateWallet;
use App\Services\Affiliate\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletServiceTest extends TestCase
{
    use RefreshDatabase;

    protected WalletService $walletService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->walletService = app(WalletService::class);
    }

    /** @test */
    public function it_adds_pending_balance()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $wallet = $promoter->wallet;

        $this->walletService->addPendingBalance($promoter->id, 100.00);

        $this->assertEquals(100.00, $wallet->fresh()->pending_balance);
        $this->assertEquals(100.00, $wallet->fresh()->lifetime_earnings);
    }

    /** @test */
    public function it_moves_pending_to_approved()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $wallet = $promoter->wallet;
        $wallet->update(['pending_balance' => 100.00, 'lifetime_earnings' => 100.00]);

        $this->walletService->movePendingToApproved($promoter->id, 50.00);

        $fresh = $wallet->fresh();
        $this->assertEquals(50.00, $fresh->pending_balance);
        $this->assertEquals(50.00, $fresh->approved_balance);
    }

    /** @test */
    public function it_moves_approved_to_paid()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $wallet = $promoter->wallet;
        $wallet->update([
            'approved_balance' => 200.00,
            'lifetime_earnings' => 500.00,
        ]);

        $this->walletService->moveApprovedToPaid($promoter->id, 100.00);

        $fresh = $wallet->fresh();
        $this->assertEquals(100.00, $fresh->approved_balance);
        $this->assertEquals(100.00, $fresh->paid_balance);
        $this->assertEquals(100.00, $fresh->lifetime_paid);
    }

    /** @test */
    public function it_deducts_pending_balance()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $wallet = $promoter->wallet;
        $wallet->update(['pending_balance' => 100.00]);

        $this->walletService->deductPendingBalance($promoter->id, 30.00);

        $this->assertEquals(70.00, $wallet->fresh()->pending_balance);
    }

    /** @test */
    public function it_gets_withdrawable_balance()
    {
        $promoter = AffiliatePromoter::factory()->create();
        $wallet = $promoter->wallet;
        $wallet->update([
            'approved_balance' => 500.00,
            'pending_balance' => 200.00,
        ]);

        $withdrawable = $this->walletService->getWithdrawableBalance($promoter->id);
        $this->assertEquals(500.00, $withdrawable);
    }
}
