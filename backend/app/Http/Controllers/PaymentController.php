<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Services\PremiumEligibilityService;
use App\Services\SubscriptionPaymentService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Legacy payment API (backward-compatible /api/* routes).
 *
 * All state-changing logic (create / submit-proof / approve / reject / re-upload)
 * is delegated to SubscriptionPaymentService — the single source of truth shared
 * with the V1 API — so the two surfaces can never drift again. These endpoints
 * only handle request validation, response shaping, and Telegram notifications.
 */
class PaymentController extends Controller
{
    public function __construct(
        protected SubscriptionPaymentService $paymentService
    ) {}

    /**
     * Get current user's payments.
     * GET /api/payments/my
     */
    public function myPayments(Request $request)
    {
        $payments = $this->paymentService->getUserPaymentHistory($request->user(), 10);

        return response()->json(['payments' => $payments]);
    }

    /**
     * Alias for myPayments — used by the legacy /user/payments route.
     * GET /api/user/payments
     */
    public function userPayments(Request $request)
    {
        return $this->myPayments($request);
    }

    /**
     * Initiate a payment.
     * POST /api/payments/initiate (and the /api/payments/initialize alias)
     */
    public function initiate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'plan_id' => 'required|exists:plans,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $plan = Plan::findOrFail($request->plan_id);
        $user = $request->user();

        // Department Premium eligibility (same rule as the V1 endpoint):
        // Premium cannot be bought where the department has not reached the
        // available-question threshold yet.
        $denial = PremiumEligibilityService::denial($user);
        if ($denial !== null) {
            return response()->json($denial, 422);
        }

        $payment = $this->paymentService->initiatePayment($user, $plan->id, $request->payment_account_id);

        return response()->json([
            'message' => 'Payment initiated successfully',
            'payment' => $payment,
            'plan'    => $plan,
        ], 201);
    }

    /**
     * Submit payment proof with additional details.
     * POST /api/payments/submit-proof
     * POST /api/payments/upload-proof
     */
    public function submitPaymentProof(Request $request, TelegramService $telegramService)
    {
        try {
            \Log::info('Payment proof submission attempt', [
                'request_data' => $request->all(),
                'has_file' => $request->hasFile('screenshot'),
                'file_info' => $request->hasFile('screenshot') ? [
                    'name' => $request->file('screenshot')->getClientOriginalName(),
                    'size' => $request->file('screenshot')->getSize(),
                    'mime' => $request->file('screenshot')->getMimeType(),
                ] : null
            ]);

            $validator = Validator::make($request->all(), [
                'plan_id'            => 'required|exists:plans,id',
                'amount'             => 'required|numeric|min:0',
                'payment_account_id' => 'nullable|exists:payment_accounts,id',
                'transaction_id'     => ['nullable', 'string', SubscriptionPayment::transactionIdUniqueRule($request->user()->id)],
                'payment_method'     => 'nullable|string',
                'screenshot'         => 'required|image|mimes:jpg,jpeg,png|max:4096',
                'payment_date'       => 'nullable|date',
                'notes'              => 'nullable|string',
            ], [
                'transaction_id.unique' => SubscriptionPayment::TX_ID_UNIQUE_MESSAGE,
            ]);

            if ($validator->fails()) {
                \Log::error('Payment proof validation failed', [
                    'errors' => $validator->errors()->toArray(),
                    'request_data' => $request->all()
                ]);
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $user = $request->user();

            // Same Department Premium eligibility rule as initiate() — checked
            // BEFORE the screenshot touches disk so an ineligible department
            // never leaves an orphaned upload.
            $denial = PremiumEligibilityService::denial($user);
            if ($denial !== null) {
                return response()->json($denial, 422);
            }

            $path = $request->file('screenshot')->store('payments/proofs', 'public');

            // Delegate the entire submission flow (reuse an open request OR create
            // a fresh one, plus the audit trail) to the shared service — identical
            // semantics to the V1 submit-proof endpoint.
            try {
                $payment = $this->paymentService->submitPaymentProof($user, [
                    'plan_id'            => $request->plan_id,
                    'payment_account_id' => $request->payment_account_id,
                    'amount'             => $request->amount,
                    'transaction_id'     => $request->transaction_id,
                    'payment_method'     => $request->payment_method,
                    'payment_date'       => $request->payment_date,
                    'notes'              => $request->notes,
                ], $path);
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
                \Log::warning('Legacy submit-proof: plan not found or inactive', [
                    'plan_id' => $request->plan_id,
                    'user_id' => $user->id,
                ]);

                // 422 = the client can correct this (pick a different plan).
                return response()->json([
                    'errors' => ['plan_id' => ['The selected plan is not available for payment.']],
                ], 422);
            } catch (\Exception $e) {
                \Log::error('Legacy submit-proof failed: ' . $e->getMessage(), [
                    'plan_id' => $request->plan_id,
                    'user_id' => $user->id,
                ]);

                // Unexpected failures are server-side problems, not client errors —
                // return 500 (generic message, detail stays in the log).
                return response()->json(['error' => 'Failed to process payment. Please try again.'], 500);
            }

            try {
                $telegramService->notifyAdmins(
                    "💰 <b>New Manual Payment Proof</b>\n\n" .
                    "User: {$user->name}\n" .
                    "Email: {$user->email}\n" .
                    "Amount: {$payment->amount} ETB\n" .
                    "Method: {$payment->payment_method}\n" .
                    "TX ID: {$payment->transaction_id}\n\n" .
                    "Please review in Admin Panel."
                );
            } catch (\Throwable $e) {
                \Log::error("Telegram notification failed: " . $e->getMessage());
            }

            return response()->json([
                'success' => true,
                'message' => 'Payment proof submitted successfully and is pending review.',
                'payment' => $payment,
            ], 201);
        } catch (\Throwable $e) {
            \Log::error("Payment proof submission failed unexpectedly (legacy): " . $e->getMessage(), [
                'user_id' => $request->user()?->id,
                'trace'   => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Your payment system hit a temporary issue. Please try again in a few minutes.',
            ], 500);
        }
    }

    /**
     * List all payments (admin).
     * GET /api/admin/payments
     */
    public function index()
    {
        $payments = SubscriptionPayment::with(['user', 'plan'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json(['payments' => $payments]);
    }

    /**
     * List pending payments (admin).
     * GET /api/admin/payments/pending
     */
    public function pending()
    {
        $payments = SubscriptionPayment::with(['user', 'plan'])
            ->where('status', 'pending')
            ->orderBy('created_at', 'asc')
            ->paginate(10);

        return response()->json(['payments' => $payments]);
    }

    /**
     * Approve a payment (admin).
     * POST /api/admin/payments/{id}/approve
     *
     * Delegates to the service so the legacy path creates the same
     * Subscription + ApprovedPayment + premium activation + audit trail as V1
     * (previously the legacy path skipped ApprovedPayment, making
     * legacy-approved revenue invisible to the BI dashboard).
     */
    public function approve(Request $request, $id, TelegramService $telegramService)
    {
        try {
            $payment = $this->paymentService->approvePayment($id, $request->user());
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }

        $durationDays = $payment->plan?->duration_days ?? 30;
        $approvedAt   = $payment->approved_at ?? now();
        $endDate      = $approvedAt->copy()->addDays($durationDays);

        // Notify admins of the success
        try {
            $userName = $payment->user?->name ?? 'Student';
            $telegramService->notifyAdmins("✅ <b>Payment Approved!</b>\n\nUser: {$userName}\nPremium status activated until: " . $endDate->format('M d, Y'));
        } catch (\Exception $e) {
            \Log::error("Telegram notification failed: " . $e->getMessage());
        }

        return response()->json([
            'message' => 'Payment approved successfully',
            'payment' => $payment,
            'subscription' => [
                'start_date' => $approvedAt,
                'end_date'   => $endDate,
            ],
        ]);
    }

    /**
     * Reject a payment (admin).
     * POST /api/admin/payments/{id}/reject
     */
    public function reject(Request $request, $id)
    {
        try {
            $payment = $this->paymentService->rejectPayment(
                $id,
                $request->user(),
                $request->admin_note,
                $request->rejection_reason
            );
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }

        return response()->json([
            'message' => 'Payment rejected successfully',
            'payment' => $payment,
        ]);
    }
}
