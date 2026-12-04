<?php

namespace App\Services\Affiliate;

use App\Models\Affiliate\AffiliateWithdrawal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WithdrawalService
{
    public function __construct(
        protected WalletService $walletService,
        protected SettingsService $settings
    ) {}

    /**
     * Get paginated withdrawals for a promoter.
     */
    public function getByPromoter(string $promoterId, array $filters = []): LengthAwarePaginator
    {
        $perPage = $filters['per_page'] ?? 15;

        $query = AffiliateWithdrawal::where('promoter_id', $promoterId);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Get all withdrawals (admin view).
     */
    public function getAll(array $filters = []): LengthAwarePaginator
    {
        $perPage = $filters['per_page'] ?? 15;

        $query = AffiliateWithdrawal::with(['promoter.user']);

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        if (!empty($filters['promoter_id'])) {
            $query->where('promoter_id', $filters['promoter_id']);
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Request a withdrawal.
     */
    public function request(string $promoterId, array $data): AffiliateWithdrawal
    {
        $amount = (float) $data['amount'];
        $minimumWithdrawal = $this->settings->getMinimumWithdrawal();

        if ($amount < $minimumWithdrawal) {
            throw new \InvalidArgumentException("Minimum withdrawal amount is {$minimumWithdrawal}");
        }

        $wallet = $this->walletService->getOrCreate($promoterId);

        if ($wallet->approved_balance < $amount) {
            throw new \InvalidArgumentException('Insufficient approved balance');
        }

        return DB::transaction(function () use ($promoterId, $data, $amount) {
            $fee = $this->calculateFee($amount, $data['payment_method'] ?? 'manual');

            $withdrawal = AffiliateWithdrawal::create([
                'promoter_id' => $promoterId,
                'transaction_reference' => $this->generateTransactionRef(),
                'amount' => $amount,
                'fee' => $fee,
                'net_amount' => $amount - $fee,
                'payment_method' => $data['payment_method'] ?? 'manual',
                'payment_details' => $data['payment_details'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => 'pending',
            ]);

            // Recalculate withdrawable balance
            $this->walletService->recalculateWithdrawable($promoterId);

            Log::info('Withdrawal requested', [
                'promoter_id' => $promoterId,
                'amount' => $amount,
                'reference' => $withdrawal->transaction_reference,
            ]);

            return $withdrawal;
        });
    }

    /**
     * Approve a withdrawal request.
     */
    public function approve(string $withdrawalId, int $adminId): AffiliateWithdrawal
    {
        $withdrawal = AffiliateWithdrawal::findOrFail($withdrawalId);

        $withdrawal->update([
            'status' => 'approved',
            'approved_by' => $adminId,
            'approved_at' => now(),
        ]);

        return $withdrawal->fresh();
    }

    /**
     * Mark withdrawal as paid.
     */
    public function markAsPaid(string $withdrawalId, ?string $transactionRef = null): AffiliateWithdrawal
    {
        $withdrawal = AffiliateWithdrawal::findOrFail($withdrawalId);

        DB::transaction(function () use ($withdrawal, $transactionRef) {
            $withdrawal->update([
                'status' => 'paid',
                'paid_at' => now(),
                'transaction_reference' => $transactionRef ?? $withdrawal->transaction_reference,
            ]);

            // Move approved balance to paid
            $this->walletService->moveApprovedToPaid($withdrawal->promoter_id, $withdrawal->amount);
        });

        Log::info('Withdrawal paid', [
            'withdrawal_id' => $withdrawalId,
            'promoter_id' => $withdrawal->promoter_id,
            'amount' => $withdrawal->amount,
        ]);

        return $withdrawal->fresh();
    }

    /**
     * Reject a withdrawal request.
     */
    public function reject(string $withdrawalId, string $reason, int $adminId): AffiliateWithdrawal
    {
        $withdrawal = AffiliateWithdrawal::findOrFail($withdrawalId);

        DB::transaction(function () use ($withdrawal, $reason, $adminId) {
            $withdrawal->update([
                'status' => 'rejected',
                'admin_notes' => $reason,
                'rejected_at' => now(),
            ]);

            // Recalculate withdrawable balance - funds go back
            $this->walletService->recalculateWithdrawable($withdrawal->promoter_id);
        });

        return $withdrawal->fresh();
    }

    /**
     * Calculate withdrawal fee based on payment method.
     */
    protected function calculateFee(float $amount, string $method): float
    {
        return match ($method) {
            'telebirr' => $amount * 0.01, // 1% fee
            'cbe' => 0, // No fee for bank transfer
            'bank' => 0,
            default => $amount * 0.02, // 2% for other methods
        };
    }

    /**
     * Generate a unique transaction reference.
     */
    protected function generateTransactionRef(): string
    {
        return 'WTH-' . strtoupper(Str::random(4)) . '-' . time();
    }
}
