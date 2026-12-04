<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliateAdRevenue;
use App\Models\Affiliate\AffiliateCommission;
use App\Models\Affiliate\AffiliatePremiumCommission;
use App\Models\SubscriptionPayment;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CommissionService
{
    public function __construct(
        protected SettingsService $settings,
        protected WalletService $walletService
    ) {}

    /**
     * Get paginated commissions for a promoter.
     */
    public function getByPromoter(string $promoterId, array $filters = []): LengthAwarePaginator
    {
        $perPage = $filters['per_page'] ?? 15;

        $query = AffiliateCommission::where('promoter_id', $promoterId);

        if (!empty($filters['type'])) {
            $query->where('type', $filters['type']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Create commission from ad revenue.
     */
    public function createFromAdRevenue(AffiliateAdRevenue $adRevenue): AffiliateCommission
    {
        return DB::transaction(function () use ($adRevenue) {
            $commission = AffiliateCommission::create([
                'promoter_id' => $adRevenue->promoter_id,
                'type' => 'ad',
                'source_id' => $adRevenue->id,
                'source_type' => 'App\Models\Affiliate\AffiliateAdRevenue',
                'amount' => $adRevenue->commission_amount,
                'commission_rate' => $adRevenue->commission_rate,
                'currency' => $adRevenue->currency,
                'status' => 'pending',
                'description' => "Ad revenue commission for {$adRevenue->revenue_date}",
            ]);

            // Update wallet
            $this->walletService->addPendingBalance($adRevenue->promoter_id, $adRevenue->commission_amount);

            return $commission;
        });
    }

    /**
     * Create commission from a premium subscription payment.
     */
    public function createFromPremiumPayment(SubscriptionPayment $payment, string $promoterId): AffiliateCommission
    {
        $commissionRate = $this->settings->getPremiumCommissionRate();
        $commissionAmount = $payment->amount * ($commissionRate / 100);

        return DB::transaction(function () use ($payment, $promoterId, $commissionRate, $commissionAmount) {
            $premiumCommission = AffiliatePremiumCommission::create([
                'user_id' => $payment->user_id,
                'subscription_payment_id' => $payment->id,
                'promoter_id' => $promoterId,
                'premium_amount' => $payment->amount,
                'commission_rate' => $commissionRate,
                'commission_amount' => round($commissionAmount, 2),
                'status' => 'pending',
            ]);

            $commission = AffiliateCommission::create([
                'promoter_id' => $promoterId,
                'type' => 'premium',
                'source_id' => $premiumCommission->id,
                'source_type' => 'App\Models\Affiliate\AffiliatePremiumCommission',
                'amount' => round($commissionAmount, 2),
                'commission_rate' => $commissionRate,
                'currency' => 'ETB',
                'status' => 'pending',
                'description' => "Premium subscription commission for payment #{$payment->id}",
            ]);

            // Update wallet
            $this->walletService->addPendingBalance($promoterId, round($commissionAmount, 2));

            Log::info('Premium commission created', [
                'promoter_id' => $promoterId,
                'payment_id' => $payment->id,
                'amount' => $commissionAmount,
            ]);

            return $commission;
        });
    }

    /**
     * Create a bonus commission manually.
     */
    public function createBonus(string $promoterId, float $amount, string $description, ?int $createdBy = null): AffiliateCommission
    {
        return DB::transaction(function () use ($promoterId, $amount, $description, $createdBy) {
            $commission = AffiliateCommission::create([
                'promoter_id' => $promoterId,
                'type' => 'bonus',
                'amount' => $amount,
                'commission_rate' => 100,
                'currency' => 'ETB',
                'status' => 'approved', // Bonus is immediately approved
                'description' => $description,
                'created_by' => $createdBy,
            ]);

            $this->walletService->addApprovedBalance($promoterId, $amount);

            return $commission;
        });
    }

    /**
     * Approve a commission.
     */
    public function approve(string $commissionId, int $adminId): AffiliateCommission
    {
        $commission = AffiliateCommission::findOrFail($commissionId);
        $commission->update([
            'status' => 'approved',
            'approved_by' => $adminId,
            'approved_at' => now(),
        ]);

        // Move from pending to approved in wallet
        $this->walletService->movePendingToApproved($commission->promoter_id, $commission->amount);

        return $commission;
    }

    /**
     * Reject a commission.
     */
    public function reject(string $commissionId, string $reason, int $adminId): AffiliateCommission
    {
        $commission = AffiliateCommission::findOrFail($commissionId);
        $commission->update([
            'status' => 'rejected',
            'admin_notes' => $reason,
        ]);

        // Remove from pending balance
        $this->walletService->deductPendingBalance($commission->promoter_id, $commission->amount);

        return $commission;
    }

    /**
     * Mark commission as paid.
     */
    public function markAsPaid(string $commissionId, string $transactionRef): AffiliateCommission
    {
        $commission = AffiliateCommission::findOrFail($commissionId);
        $commission->update([
            'status' => 'paid',
            'paid_at' => now(),
            'transaction_reference' => $transactionRef,
        ]);

        $this->walletService->moveApprovedToPaid($commission->promoter_id, $commission->amount);

        return $commission;
    }

    /**
     * Release pending commissions that have passed the holding period.
     */
    public function releasePending(): int
    {
        $holdingDays = $this->settings->getHoldingDays();
        $cutoff = now()->subDays($holdingDays);

        $count = AffiliateCommission::where('status', 'pending')
            ->where('created_at', '<=', $cutoff)
            ->count();

        AffiliateCommission::where('status', 'pending')
            ->where('created_at', '<=', $cutoff)
            ->update([
                'status' => 'approved',
                'approved_at' => now(),
            ]);

        // Note: wallet balance moves happen in batch via UpdateWalletBalances job

        Log::info("Released {$count} pending commissions");
        return $count;
    }
}
