<?php

namespace App\Services\Payment;

use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\SubscriptionPaymentService;
use App\Services\TelegramService;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    protected TelegramService $telegramService;

    public function __construct(
        TelegramService $telegramService,
        protected SubscriptionPaymentService $subscriptionPaymentService
    ) {
        $this->telegramService = $telegramService;
    }

    public function myPayments(User $user, int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return $user->subscriptionPayments()->with('plan')->orderBy('created_at', 'desc')->paginate($perPage);
    }

    public function initiate(int $planId, User $user): array
    {
        $plan = Plan::findOrFail($planId);

        // Delegate through the shared, race-safe flow (row lock + partial
        // unique index on open requests) so this class can never create a
        // duplicate open request or trip the unique index with a 500.
        $payment = $this->subscriptionPaymentService->initiatePayment($user, $plan->id);

        return [
            'payment' => $payment,
            'plan' => $plan,
        ];
    }

    public function submitPaymentProof(User $user, array $data, $screenshotFile): array
    {
        $transactionId = $data['transaction_id'] ?? 'MANUAL-' . $user->id . '-' . now()->timestamp;
        $paymentMethod = $data['payment_method'] ?? 'Manual';

        $path = $screenshotFile->store('payments/proofs', 'public');

        // Delegate the whole reuse-or-create flow (row lock + partial unique
        // index) to the shared service instead of a blind insert, so this
        // surface can never bypass the duplicate-open invariant either.
        $payment = $this->subscriptionPaymentService->submitPaymentProof($user, [
            'plan_id'        => $data['plan_id'],
            'amount'         => $data['amount'],
            'transaction_id' => $transactionId,
            'payment_method' => $paymentMethod,
            'notes'          => $data['notes'] ?? null,
        ], $path);

        try {
            $this->telegramService->notifyAdmins(
                "💰 <b>New Manual Payment Proof</b>\n\n" .
                "User: {$user->name}\n" .
                "Email: {$user->email}\n" .
                "Amount: {$data['amount']} ETB\n" .
                "Method: {$paymentMethod}\n" .
                "TX ID: {$transactionId}\n\n" .
                "Please review in Admin Panel."
            );
        } catch (\Exception $e) {
            Log::error("Telegram notification failed: " . $e->getMessage());
        }

        return ['payment' => $payment];
    }

    public function getPaginated(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return SubscriptionPayment::with(['user', 'plan'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getPending(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return SubscriptionPayment::with(['user', 'plan'])
            ->where('status', 'pending')
            ->orderBy('created_at', 'asc')
            ->paginate($perPage);
    }

    public function approve(SubscriptionPayment $payment, User $admin): SubscriptionPayment
    {
        $payment->update([
            'status' => 'approved',
            'admin_id' => $admin->id,
        ]);

        $plan = $payment->plan;
        $user = $payment->user;

        $startDate = now();
        $endDate = now()->addDays($plan->duration_days);

        Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => 'active',
            'source' => 'payment',
            'created_by' => $admin->id,
        ]);

        $user->update([
            'is_premium' => true,
            'premium_expires_at' => $endDate,
        ]);

        try {
            $this->telegramService->notifyAdmins("✅ <b>Payment Approved!</b>\n\nUser: {$user->name}\nPremium status activated until: " . $endDate->format('M d, Y'));
        } catch (\Exception $e) {
            Log::error("Telegram notification failed: " . $e->getMessage());
        }

        return $payment->fresh();
    }

    public function reject(SubscriptionPayment $payment, User $admin): SubscriptionPayment
    {
        $payment->update([
            'status' => 'rejected',
            'admin_id' => $admin->id,
        ]);

        return $payment->fresh();
    }
}
