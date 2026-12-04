<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateWallet;
use App\Models\Affiliate\AffiliateWithdrawal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WalletService
{
    /**
     * Get or create a wallet for a promoter.
     */
    public function getOrCreate(string $promoterId): AffiliateWallet
    {
        return AffiliateWallet::firstOrCreate(
            ['promoter_id' => $promoterId],
            [
                'pending_balance' => 0,
                'approved_balance' => 0,
                'paid_balance' => 0,
                'withdrawable_balance' => 0,
                'lifetime_earnings' => 0,
                'lifetime_paid' => 0,
            ]
        );
    }

    /**
     * Add to pending balance.
     */
    public function addPendingBalance(string $promoterId, float $amount): AffiliateWallet
    {
        $wallet = $this->getOrCreate($promoterId);

        $wallet->increment('pending_balance', $amount);
        $wallet->increment('lifetime_earnings', $amount);

        $this->logWalletChange($promoterId, 'add_pending', $amount);

        return $wallet->fresh();
    }

    /**
     * Deduct from pending balance (e.g., on rejection).
     */
    public function deductPendingBalance(string $promoterId, float $amount): AffiliateWallet
    {
        $wallet = $this->getOrCreate($promoterId);
        $wallet->decrement('pending_balance', $amount);
        $wallet->decrement('lifetime_earnings', $amount);

        return $wallet->fresh();
    }

    /**
     * Move pending to approved balance.
     */
    public function movePendingToApproved(string $promoterId, float $amount): AffiliateWallet
    {
        $wallet = $this->getOrCreate($promoterId);
        $wallet->decrement('pending_balance', $amount);
        $wallet->increment('approved_balance', $amount);

        return $wallet->fresh();
    }

    /**
     * Add directly to approved balance.
     */
    public function addApprovedBalance(string $promoterId, float $amount): AffiliateWallet
    {
        $wallet = $this->getOrCreate($promoterId);
        $wallet->increment('approved_balance', $amount);
        $wallet->increment('lifetime_earnings', $amount);

        return $wallet->fresh();
    }

    /**
     * Move approved to paid balance.
     */
    public function moveApprovedToPaid(string $promoterId, float $amount): AffiliateWallet
    {
        $wallet = $this->getOrCreate($promoterId);
        $wallet->decrement('approved_balance', $amount);
        $wallet->increment('paid_balance', $amount);
        $wallet->increment('lifetime_paid', $amount);

        return $wallet->fresh();
    }

    /**
     * Recalculate withdrawable balance.
     * Withdrawable = approved_balance - pending_withdrawals
     */
    public function recalculateWithdrawable(string $promoterId): AffiliateWallet
    {
        $wallet = $this->getOrCreate($promoterId);

        $pendingWithdrawals = AffiliateWithdrawal::where('promoter_id', $promoterId)
            ->whereIn('status', ['pending', 'approved'])
            ->sum('amount');

        $wallet->update([
            'withdrawable_balance' => max(0, $wallet->approved_balance - $pendingWithdrawals),
            'last_calculated_at' => now(),
        ]);

        return $wallet->fresh();
    }

    /**
     * Update all wallet balances (batch job).
     */
    public function updateAllBalances(): array
    {
        $promoters = AffiliatePromoter::where('status', 'active')->get();
        $results = ['updated' => 0, 'errors' => 0];

        foreach ($promoters as $promoter) {
            try {
                $this->recalculateWithdrawable($promoter->id);
                $results['updated']++;
            } catch (\Exception $e) {
                $results['errors']++;
                Log::error('Failed to update wallet balance', [
                    'promoter_id' => $promoter->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        Log::info('Wallet balances updated', $results);
        return $results;
    }

    /**
     * Log wallet change for auditing.
     */
    protected function logWalletChange(string $promoterId, string $action, float $amount): void
    {
        Log::info('Wallet change', [
            'promoter_id' => $promoterId,
            'action' => $action,
            'amount' => $amount,
        ]);
    }
}
