<?php

namespace App\Http\Controllers\Api\V1\Payment;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\PaymentAccount;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Services\PremiumEligibilityService;
use App\Services\SubscriptionPaymentService;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class PaymentController extends BaseController
{
    public function __construct(
        protected SubscriptionPaymentService $paymentService
    ) {}

    // ──────────────────────────────────────────────────
    // Student: My Payments
    // ──────────────────────────────────────────────────

    public function myPayments(Request $request)
    {
        $payments = $this->paymentService->getUserPaymentHistory($request->user());

        return $this->paginatedResponse($payments);
    }

    /**
     * GET /api/v1/payments/my-pending
     * Returns the student's latest open (pending / re_upload_requested) payment.
     * Used by Phase 10 student dashboard.
     */
    public function myPendingPayment(Request $request)
    {
        $payment = $this->paymentService->getUserPendingPayment($request->user());

        if (!$payment) {
            return $this->successResponse(null, 'No pending payment request found.');
        }

        return $this->successResponse($this->formatPaymentForStudent($payment));
    }

    // ──────────────────────────────────────────────────
    // Phase 2: Payment Instructions
    // ──────────────────────────────────────────────────

    /**
     * GET /api/v1/plans/{planId}/payment-instructions
     * Returns plan details + all active payment accounts (Telebirr, CBE Birr, etc.)
     * for the student to know where to send money.
     */
    public function getPaymentInstructions(int $planId)
    {
        $plan = Plan::where('is_active', true)->findOrFail($planId);

        if ((float) $plan->price <= 0) {
            return $this->errorResponse('This plan does not require payment.', 400);
        }

        $paymentAccounts = PaymentAccount::active()->get()->map(function ($account) {
            return [
                'id'                  => $account->id,
                'name'                => $account->name,
                'account_number'      => $account->account_number,
                'account_holder_name' => $account->account_holder_name,
                'bank_name'           => $account->bank_name,
                'account_type'        => $account->account_type,
                'qr_code'             => $account->qr_code,
                'instructions'        => $account->instructions,
            ];
        });

        return $this->successResponse([
            'plan' => [
                'id'            => $plan->id,
                'name'          => $plan->name,
                'price'         => (float) $plan->price,
                'currency'      => 'ETB',
                'duration_days' => $plan->duration_days,
                'description'   => $plan->description,
            ],
            'payment_accounts' => $paymentAccounts,
            'instructions'     => [
                '1' => "Send exactly ETB {$plan->price} to one of the accounts listed.",
                '2' => 'Save your payment receipt / screenshot.',
                '3' => 'Return here and upload the receipt to activate your subscription.',
            ],
        ]);
    }

    // ──────────────────────────────────────────────────
    // Phase 4: Submit Payment Proof
    // ──────────────────────────────────────────────────

    public function initiate(Request $request)
    {
        try {
            $validator = \Validator::make($request->all(), [
                'plan_id' => 'required|exists:plans,id',
            ]);

            if ($validator->fails()) {
                return $this->validationErrorResponse($validator->errors()->toArray());
            }

            $plan = Plan::findOrFail($request->plan_id);

            if ((float) $plan->price <= 0) {
                return $this->errorResponse('Cannot initiate payment for a free plan', 400);
            }

            $user = $request->user();

            // Access rule: a student must select a department BEFORE upgrading
            // to Premium (frontend shows the profile-completion popup for the
            // same reason; this keeps the rule enforced server-side too).
            if ($user && ! $user->department_id) {
                return response()->json([
                    'success' => false,
                    'message' => 'Select your department before upgrading to Premium.',
                    'error_code' => 'DEPARTMENT_REQUIRED',
                ], 422);
            }

            // Department Premium eligibility: Premium cannot be sold where
            // the department has not reached the available-question
            // threshold yet (dynamically computed — never hardcoded).
            $denial = PremiumEligibilityService::denial($user);
            if ($denial !== null) {
                return response()->json($denial, 422);
            }

            $payment = $this->paymentService->initiatePayment($user, $plan->id, $request->payment_account_id);

            return $this->createdResponse([
                'payment' => $payment,
                'plan'    => $plan,
            ], 'Payment initiated successfully');
        } catch (\Throwable $e) {
            \Log::error('Payment initiate failed: ' . $e->getMessage(), [
                'user_id' => $request->user()?->id,
                'plan_id' => $request->plan_id,
                'trace'   => $e->getTraceAsString(),
            ]);
            return $this->errorResponse('Failed to initiate payment. Please try again.', 500);
        }
    }

    public function submitPaymentProof(Request $request, TelegramService $telegramService)
    {
        try {
            return $this->processPaymentProof($request, $telegramService);
        } catch (\Throwable $e) {
            \Log::error("Payment proof submission failed unexpectedly: " . $e->getMessage(), [
                'user_id' => $request->user()?->id,
                'trace'   => $e->getTraceAsString(),
            ]);
            return $this->errorResponse('Your payment system hit a temporary issue. Please try again in a few minutes.', 500);
        }
    }

    private function processPaymentProof(Request $request, TelegramService $telegramService)
    {
        $validator = \Validator::make($request->all(), [
            'plan_id'            => 'required|exists:plans,id',
            'amount'             => 'required|numeric|min:0',
            'payment_account_id' => 'nullable|exists:payment_accounts,id',
            'transaction_id'     => ['nullable', 'string', SubscriptionPayment::transactionIdUniqueRule($request->user()->id)],
            'payment_method'     => 'nullable|string|max:100',
            'screenshot'         => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'payment_date'       => 'nullable|date|before_or_equal:today',
            'notes'              => 'nullable|string|max:1000',
        ], [
            'transaction_id.unique' => SubscriptionPayment::TX_ID_UNIQUE_MESSAGE,
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user = $request->user();

        // Same rule as initiate(): department must be selected before any
        // Premium upgrade payment is accepted.
        if ($user && ! $user->department_id) {
            return response()->json([
                'success' => false,
                'message' => 'Select your department before upgrading to Premium.',
                'error_code' => 'DEPARTMENT_REQUIRED',
            ], 422);
        }

        // Same rule as initiate(): the department must actually HAVE Premium
        // available (question threshold reached) before payment proof is
        // accepted.
        $denial = PremiumEligibilityService::denial($user);
        if ($denial !== null) {
            return response()->json($denial, 422);
        }

        $plan = Plan::where('is_active', true)->find($request->plan_id);

        if (!$plan) {
            return $this->validationErrorResponse([
                'plan_id' => ['The selected plan is not available for payment.'],
            ]);
        }

        if ((float) $plan->price <= 0) {
            return $this->errorResponse('Cannot submit payment for a free plan', 400);
        }

        // The whole submission flow (reuse an open request OR create a fresh
        // one, plus audit trail) lives in the shared service so the V1 and
        // legacy APIs can never drift. Approved/rejected payments are never
        // matched, so renewals create a new payment request.
        try {
            $path = $request->file('screenshot')->store('payments/proofs', 'public');
        } catch (\Throwable $e) {
            \Log::error("Payment screenshot storage failed: " . $e->getMessage());
            return $this->errorResponse('Failed to upload payment screenshot. Please try again.', 500);
        }

        try {
            $payment = $this->paymentService->submitPaymentProof($user, [
                'plan_id'            => $plan->id,
                'payment_account_id' => $request->payment_account_id,
                'amount'             => $request->amount,
                'transaction_id'     => $request->transaction_id,
                'payment_method'     => $request->payment_method,
                'payment_date'       => $request->payment_date,
                'notes'              => $request->notes,
            ], $path);
        } catch (\Throwable $e) {
            \Log::error("Payment creation failed: " . $e->getMessage(), [
                'user_id'  => $user->id,
                'plan_id'  => $plan->id,
                'trace'    => $e->getTraceAsString(),
            ]);
            // Never echo the exception (it may contain SQL / constraint text) to
            // the student; the full detail is in the log above.
            return $this->errorResponse('Failed to process payment. Please try again.', 500);
        }

        try {
            $planName = $payment->plan?->name ?? $plan->name;
            $telegramService->notifyAdmins(
                "💰 <b>New Manual Payment Proof</b>\n\n" .
                "User: {$user->name}\n" .
                "Email: {$user->email}\n" .
                "Plan: {$planName}\n" .
                "Amount: {$payment->amount} ETB\n" .
                "Method: {$payment->payment_method}\n" .
                "TX ID: {$payment->transaction_id}\n" .
                ($request->payment_date ? "Payment Date: {$request->payment_date}\n" : '') .
                "\nPlease review in Admin Panel."
            );
        } catch (\Throwable $e) {
            \Log::error("Telegram notification failed: " . $e->getMessage());
        }

        return $this->createdResponse([
            'payment' => $this->formatPaymentForStudent($payment),
        ], 'Payment proof submitted successfully. Our finance team will verify your payment within 24 hours.');
    }

    // ──────────────────────────────────────────────────
    // Phase 10: Student Re-upload
    // ──────────────────────────────────────────────────

    public function reUploadReceipt(Request $request, int $id, TelegramService $telegramService)
    {
        $validator = \Validator::make($request->all(), [
            'screenshot'     => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'transaction_id' => ['nullable', 'string', SubscriptionPayment::transactionIdUniqueRule($request->user()->id, $id)],
            'payment_method' => 'nullable|string|max:100',
            'payment_date'   => 'nullable|date|before_or_equal:today',
            'notes'          => 'nullable|string|max:1000',
        ], [
            'transaction_id.unique' => SubscriptionPayment::TX_ID_UNIQUE_MESSAGE,
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user = $request->user();

        // Same Department Premium eligibility rule: a proof re-upload is part
        // of the purchase flow, so an ineligible department cannot use it to
        // finish a payment either.
        $denial = PremiumEligibilityService::denial($user);
        if ($denial !== null) {
            return response()->json($denial, 422);
        }

        // IDOR guard: a student may only re-upload their OWN payment request.
        // Check ownership BEFORE storing the screenshot so a cross-student
        // attempt returns 404 (not a 500 from the service's uncaught exception,
        // and not a 403 that would leak payment existence) and never leaves an
        // orphaned file on disk.
        $payment = SubscriptionPayment::find($id);
        if (!$payment || (int) $payment->user_id !== (int) $user->id) {
            return $this->notFoundResponse('Payment request not found.');
        }
        if ($payment->status !== 're_upload_requested') {
            return $this->errorResponse('This payment request is not awaiting re-upload.', 400);
        }

        $path = $request->file('screenshot')->store('payments/proofs', 'public');

        $payment = $this->paymentService->reUploadPayment($id, $user, [
            'screenshot'     => $path,
            'transaction_id' => $request->transaction_id,
            'payment_method' => $request->payment_method,
            'payment_date'   => $request->payment_date,
            'notes'          => $request->notes,
        ]);

        try {
            $telegramService->notifyAdmins(
                "🔄 <b>Receipt Re-uploaded</b>\n\n" .
                "User: {$user->name}\n" .
                "Plan: {$payment->plan->name}\n" .
                "Amount: {$payment->amount} ETB\n" .
                "TX ID: {$payment->transaction_id}\n" .
                "\nPayment is now pending verification again."
            );
        } catch (\Throwable $e) {
            \Log::error("Telegram notification failed: " . $e->getMessage());
        }

        return $this->successResponse(
            $this->formatPaymentForStudent($payment),
            'Receipt re-uploaded successfully. Awaiting verification.'
        );
    }

    // ──────────────────────────────────────────────────
    // Admin: List & Details
    // ──────────────────────────────────────────────────

    public function index(Request $request)
    {
        $query = SubscriptionPayment::with(['user', 'plan', 'paymentAccount'])
            ->orderBy('created_at', 'desc');

        // Optional status filter
        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $payments = $query->paginate(15);

        return $this->paginatedResponse($payments);
    }

    public function pending()
    {
        $payments = SubscriptionPayment::with(['user', 'plan', 'paymentAccount'])
            ->whereIn('status', ['pending', 're_upload_requested'])
            ->orderBy('created_at', 'asc')
            ->paginate(15);

        return $this->paginatedResponse($payments);
    }

    /**
     * GET /api/v1/admin/payments/{id}/details
     * Full payment detail view for admin (Phase 7).
     */
    public function details(int $id)
    {
        $payment = $this->paymentService->getPaymentDetails($id);

        return $this->successResponse([
            // Student Information
            'student' => [
                'id'         => $payment->user->id,
                'name'       => $payment->user->name,
                'email'      => $payment->user->email,
                'department' => $payment->user->department->name ?? $payment->user->department ?? null,
            ],

            // Subscription / Plan Info
            'plan' => [
                'id'            => $payment->plan->id,
                'name'          => $payment->plan->name,
                'price'         => (float) $payment->plan->price,
                'duration_days' => $payment->plan->duration_days,
                'currency'      => 'ETB',
            ],

            // Payment Info
            'payment' => [
                'id'                   => $payment->id,
                'status'               => $payment->status,
                'status_label'         => $payment->status_label,
                'amount'               => (float) $payment->amount,
                'payment_method'       => $payment->payment_method,
                'transaction_id'       => $payment->transaction_id,
                'payment_date'         => $payment->payment_date?->format('M d, Y'),
                'submitted_at'         => $payment->created_at?->format('M d, Y h:i A'),
                'receipt_uploaded_at'  => $payment->receipt_uploaded_at?->format('M d, Y h:i A'),
                'notes'                => $payment->notes,
                'admin_note'           => $payment->admin_note,
                'rejection_reason'     => $payment->rejection_reason,
                'rejection_reason_label' => $payment->rejection_reason_label,
                'payment_account'      => $payment->paymentAccount ? [
                    'id'             => $payment->paymentAccount->id,
                    'name'           => $payment->paymentAccount->name,
                    'account_number' => $payment->paymentAccount->account_number,
                    'bank_name'      => $payment->paymentAccount->bank_name,
                ] : null,
            ],

            // Receipt images (direct public URL — admin never needs to download)
            'receipt' => [
                'screenshot_url'          => $payment->screenshot_url,
                'previous_screenshot_url' => $payment->previous_screenshot_url,
            ],

            // Admin action metadata
            'admin_action' => $payment->admin ? [
                'admin_id'   => $payment->admin->id,
                'admin_name' => $payment->admin->name,
                'approved_at' => $payment->approved_at?->format('M d, Y h:i A'),
            ] : null,

            // Audit trail
            'audit_log' => $payment->auditLogs->map(fn($log) => [
                'event'       => $log->event,
                'event_label' => $log->event_label,
                'actor_name'  => $log->actor?->name ?? 'System',
                'actor_type'  => $log->actor_type,
                'old_status'  => $log->old_status,
                'new_status'  => $log->new_status,
                'notes'       => $log->notes,
                'timestamp'   => $log->created_at?->format('M d, Y h:i A'),
            ]),

            // Available rejection reasons for admin dropdown
            'rejection_reasons' => SubscriptionPayment::REJECTION_REASONS,
        ]);
    }

    /**
     * GET /api/v1/admin/payments/{id}/audit-log
     * Returns just the audit log for a payment (lightweight).
     */
    public function auditLog(int $id)
    {
        $logs = $this->paymentService->getAuditLog($id);

        return $this->successResponse($logs->map(fn($log) => [
            'event'       => $log->event,
            'event_label' => $log->event_label,
            'actor_name'  => $log->actor?->name ?? 'System',
            'actor_type'  => $log->actor_type,
            'old_status'  => $log->old_status,
            'new_status'  => $log->new_status,
            'notes'       => $log->notes,
            'metadata'    => $log->metadata,
            'timestamp'   => $log->created_at?->toISOString(),
        ]));
    }

    // ──────────────────────────────────────────────────
    // Admin: Approve / Reject / Request Re-upload
    // ──────────────────────────────────────────────────

    /**
     * POST /api/v1/admin/payments/{id}/approve (Phase 9 Option 1)
     * Bug-fixed: allows approving both 'pending' AND 're_upload_requested' payments.
     */
    public function approve(Request $request, $id, TelegramService $telegramService)
    {
        $payment = SubscriptionPayment::findOrFail($id);

        // FIXED: was checking !== 'pending', now uses isActionable()
        if (!$payment->isActionable()) {
            return $this->errorResponse(
                "Payment cannot be approved. Current status: {$payment->status_label}",
                400
            );
        }

        $admin = $request->user();
        try {
            $payment = $this->paymentService->approvePayment($id, $admin);
        } catch (\Throwable $e) {
            \Log::error("Api/V1/PaymentController approve error for ID {$id}: " . $e->getMessage());
            return $this->errorResponse($e->getMessage(), 400);
        }

        try {
            $durationDays = $payment->plan?->duration_days ?? 30;
            $expiresAt = $payment->approved_at ? $payment->approved_at->copy()->addDays($durationDays)->format('M d, Y') : now()->addDays($durationDays)->format('M d, Y');
            $userName = $payment->user?->name ?? 'Student';
            $planName = $payment->plan?->name ?? 'Premium Plan';
            $telegramService->notifyAdmins(
                "✅ <b>Payment Approved!</b>\n\n" .
                "User: {$userName}\n" .
                "Plan: {$planName}\n" .
                "Premium active until: {$expiresAt}"
            );
        } catch (\Throwable $e) {
            \Log::error("Telegram notification failed: " . $e->getMessage());
        }

        $durationDays = $payment->plan?->duration_days ?? 30;
        $approvedAt = $payment->approved_at ?? now();

        return $this->successResponse([
            'payment'       => $payment,
            'premium_until' => $approvedAt->copy()->addDays($durationDays)->toISOString(),
        ], 'Payment approved successfully. Premium subscription activated.');
    }

    /**
     * POST /api/v1/admin/payments/{id}/reject (Phase 9 Option 2)
     * Now accepts structured rejection_reason enum + admin_note.
     */
    public function reject(Request $request, $id, TelegramService $telegramService)
    {
        $validator = \Validator::make($request->all(), [
            'admin_note'       => 'required|string|min:3|max:1000',
            'rejection_reason' => 'nullable|string|in:' . implode(',', array_keys(SubscriptionPayment::REJECTION_REASONS)),
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $admin   = $request->user();
        $payment = $this->paymentService->rejectPayment(
            $id,
            $admin,
            $request->admin_note,
            $request->rejection_reason
        );

        try {
            $reasonLabel = $payment->rejection_reason_label ?? 'Manual review';
            $telegramService->notifyAdmins(
                "❌ <b>Payment Rejected</b>\n\n" .
                "User: {$payment->user->name}\n" .
                "Plan: {$payment->plan->name}\n" .
                "Amount: {$payment->amount} ETB\n" .
                "Reason: {$reasonLabel}\n" .
                "Admin: {$admin->name}\n" .
                "\nStudent has been notified."
            );
        } catch (\Exception $e) {
            \Log::error("Telegram notification failed: " . $e->getMessage());
        }

        return $this->successResponse($payment, 'Payment rejected. Student has been notified.');
    }

    /**
     * POST /api/v1/admin/payments/{id}/request-re-upload (Phase 9 Option 3)
     */
    public function requestReUpload(Request $request, int $id, TelegramService $telegramService)
    {
        $validator = \Validator::make($request->all(), [
            'admin_note' => 'required|string|min:3|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $admin   = $request->user();
        $payment = $this->paymentService->requestReUpload($id, $admin, $request->admin_note, $telegramService);

        try {
            $telegramService->notifyAdmins(
                "📎 <b>Re-upload Requested</b>\n\n" .
                "User: {$payment->user->name}\n" .
                "Plan: {$payment->plan->name}\n" .
                "Amount: {$payment->amount} ETB\n" .
                "Reason: {$request->admin_note}\n" .
                "Admin: {$admin->name}\n" .
                "\nAwaiting clearer receipt from student."
            );
        } catch (\Exception $e) {
            \Log::error("Telegram notification failed: " . $e->getMessage());
        }

        return $this->successResponse($payment, 'Re-upload requested. Student has been notified.');
    }

    // ──────────────────────────────────────────────────
    // Reports
    // ──────────────────────────────────────────────────

    public function reports()
    {
        $reports = $this->paymentService->getReports();

        return $this->successResponse($reports);
    }

    /**
     * GET /api/v1/admin/payments/telegram-summary
     * Sends a daily Telegram digest of payment activity from the last 24 hours.
     * Designed to be triggered by a cron job.
     */
    public function telegramSummary(TelegramService $telegramService)
    {
        $since = now()->subDay();

        $pending   = SubscriptionPayment::pending()->where('created_at', '>=', $since)->count();
        $approved  = SubscriptionPayment::approved()->where('created_at', '>=', $since)->count();
        $rejected  = SubscriptionPayment::rejected()->where('created_at', '>=', $since)->count();
        $reUpload  = SubscriptionPayment::reUploadRequested()->where('created_at', '>=', $since)->count();

        $totalRevenue = SubscriptionPayment::approved()
            ->where('created_at', '>=', $since)
            ->sum('amount');

        $totalRequests = $pending + $approved + $rejected + $reUpload;

        // ── Audit log counts (actions taken in the last 24h) ──
        $auditSubmits     = \App\Models\PaymentAuditLog::where('event', 'submitted')->where('created_at', '>=', $since)->count();
        $auditApproves    = \App\Models\PaymentAuditLog::where('event', 'approved')->where('created_at', '>=', $since)->count();
        $auditRejects     = \App\Models\PaymentAuditLog::where('event', 'rejected')->where('created_at', '>=', $since)->count();
        $auditReUploadReq = \App\Models\PaymentAuditLog::where('event', 're_upload_requested')->where('created_at', '>=', $since)->count();
        $auditReUploads   = \App\Models\PaymentAuditLog::where('event', 're_uploaded')->where('created_at', '>=', $since)->count();

        $totalActions = $auditSubmits + $auditApproves + $auditRejects + $auditReUploadReq + $auditReUploads;

        $message = "📊 <b>Daily Payment Summary</b>\n" .
            "Period: {$since->format('M d, H:i')} — " . now()->format('M d, H:i') . "\n\n" .
            "━━━━━━━━━━━━━━━━━\n\n" .
            "<b>Payment Status</b>\n" .
            "⏳ Pending: {$pending}\n" .
            "✅ Approved: {$approved}\n" .
            "❌ Rejected: {$rejected}\n" .
            "📎 Re-upload Req: {$reUpload}\n\n" .
            "━━━━━━━━━━━━━━━━━\n\n" .
            "💰 <b>Revenue (24h):</b> ETB " . number_format($totalRevenue, 2) . "\n" .
            "📦 <b>Total Requests:</b> {$totalRequests}\n\n" .
            "━━━━━━━━━━━━━━━━━\n\n" .
            "<b>Audit Log (24h Actions)</b>\n" .
            "📥 Submissions: {$auditSubmits}\n" .
            "✅ Approvals: {$auditApproves}\n" .
            "❌ Rejections: {$auditRejects}\n" .
            "📎 Re-upload Req: {$auditReUploadReq}\n" .
            "🔄 Re-uploads: {$auditReUploads}\n" .
            "📋 <b>Total Actions:</b> {$totalActions}";

        try {
            $telegramService->notifyAdmins($message);
            return $this->successResponse([
                'period_start' => $since->toISOString(),
                'period_end' => now()->toISOString(),
                // Flat fields (backward-compatible with existing consumers)
                'pending' => $pending,
                'approved' => $approved,
                'rejected' => $rejected,
                're_upload_requested' => $reUpload,
                'revenue_24h' => round($totalRevenue, 2),
                'currency' => 'ETB',
                // Grouped fields (new)
                'payment_status' => [
                    'pending' => $pending,
                    'approved' => $approved,
                    'rejected' => $rejected,
                    're_upload_requested' => $reUpload,
                ],
                'audit_log' => [
                    'submissions' => $auditSubmits,
                    'approvals' => $auditApproves,
                    'rejections' => $auditRejects,
                    're_upload_requests' => $auditReUploadReq,
                    're_uploads' => $auditReUploads,
                    'total_actions' => $totalActions,
                ],
            ], 'Daily payment summary sent via Telegram.');
        } catch (\Exception $e) {
            \Log::error("Telegram daily summary failed: " . $e->getMessage());
            return $this->errorResponse('Failed to send Telegram summary: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /api/v1/admin/payments/telegram-weekly
     * Sends a Telegram message with a 7-day payment trend bar chart.
     * Designed to be triggered weekly (e.g. Monday morning cron).
     */
    public function weeklySummary(TelegramService $telegramService)
    {
        $since = now()->subDays(6)->startOfDay(); // 7 days including today
        $today = now()->startOfDay();

        // Get daily approved payment revenue grouped by date
        $dailyData = SubscriptionPayment::approved()
            ->where('created_at', '>=', $since)
            ->selectRaw("DATE(created_at) as date, COUNT(*) as count, SUM(amount) as revenue")
            ->groupByRaw("DATE(created_at)")
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        // Also get pending/rejected counts per day
        $dailyPending = SubscriptionPayment::pending()
            ->where('created_at', '>=', $since)
            ->selectRaw("DATE(created_at) as date, COUNT(*) as count")
            ->groupByRaw("DATE(created_at)")
            ->get()
            ->keyBy('date');

        $dailyRejected = SubscriptionPayment::rejected()
            ->where('created_at', '>=', $since)
            ->selectRaw("DATE(created_at) as date, COUNT(*) as count")
            ->groupByRaw("DATE(created_at)")
            ->get()
            ->keyBy('date');

        // Build 7-day array with formatted dates
        $rows = [];
        $maxRevenue = 0;
        $totalRevenue = 0;
        $totalApproved = 0;
        $totalPending = 0;
        $totalRejected = 0;

        for ($i = 0; $i < 7; $i++) {
            $date = (clone $today)->subDays(6 - $i);
            $dateKey = $date->format('Y-m-d');
            $label = $date->format('D M d');

            $revenue = (float) ($dailyData[$dateKey]->revenue ?? 0);
            $approved = (int) ($dailyData[$dateKey]->count ?? 0);
            $pending = (int) ($dailyPending[$dateKey]->count ?? 0);
            $rejected = (int) ($dailyRejected[$dateKey]->count ?? 0);

            $rows[] = [
                'label'    => $label,
                'revenue'  => $revenue,
                'approved' => $approved,
                'pending'  => $pending,
                'rejected' => $rejected,
            ];

            if ($revenue > $maxRevenue) $maxRevenue = $revenue;
            $totalRevenue += $revenue;
            $totalApproved += $approved;
            $totalPending += $pending;
            $totalRejected += $rejected;
        }

        // Build the ASCII bar chart message
        $barChar = '█'; // Full block
        $barWidth = 20; // Max bar width

        $message = "📈 <b>Weekly Payment Trend</b>\n" .
            "Period: {$rows[0]['label']} — {$rows[6]['label']}\n\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━\n\n";

        foreach ($rows as $row) {
            $barLen = $maxRevenue > 0 ? max(1, (int) round(($row['revenue'] / $maxRevenue) * $barWidth)) : 0;
            $bar = str_repeat($barChar, $barLen);
            $amount = number_format($row['revenue'], 0);

            $indicators = '';
            if ($row['pending'] > 0) $indicators .= " ⏳{$row['pending']}";
            if ($row['rejected'] > 0) $indicators .= " ❌{$row['rejected']}";

            $message .= "<b>{$row['label']}</b> {$bar} ETB {$amount}{$indicators}\n";
        }

        $message .= "\n━━━━━━━━━━━━━━━━━━━━━━━━\n\n" .
            "💰 <b>Total Revenue:</b> ETB " . number_format($totalRevenue, 2) . "\n" .
            "📊 <b>Daily Avg:</b> ETB " . number_format($totalRevenue / 7, 2) . "\n" .
            "✅ <b>Approved:</b> {$totalApproved}  ⏳ <b>Pending:</b> {$totalPending}  ❌ <b>Rejected:</b> {$totalRejected}";

        try {
            $telegramService->notifyAdmins($message);
            return $this->successResponse([
                'period_start' => $rows[0]['label'],
                'period_end' => $rows[6]['label'],
                'daily_data' => $rows,
                'totals' => [
                    'revenue' => round($totalRevenue, 2),
                    'approved' => $totalApproved,
                    'pending' => $totalPending,
                    'rejected' => $totalRejected,
                    'daily_avg' => round($totalRevenue / 7, 2),
                ],
                'currency' => 'ETB',
            ], 'Weekly payment summary sent via Telegram.');
        } catch (\Exception $e) {
            \Log::error("Telegram weekly summary failed: " . $e->getMessage());
            return $this->errorResponse('Failed to send Telegram weekly summary: ' . $e->getMessage(), 500);
        }
    }

    /**
     * GET /api/v1/admin/payments/telegram-monthly
     * Sends a Telegram message with a 4-week stacked bar chart
     * showing approved vs rejected counts per week.
     * Designed to be triggered monthly (e.g. 1st of each month cron).
     */
    public function monthlySummary(TelegramService $telegramService)
    {
        $weeksBack = 4;
        $starts = [];
        $ends = [];

        // Build 4 weekly buckets: week -3, -2, -1, 0 (current partial week)
        $today = now()->endOfDay();
        for ($i = $weeksBack - 1; $i >= 0; $i--) {
            $end   = (clone $today)->subWeeks($i)->endOfWeek();
            $start = (clone $end)->subWeek()->addDay()->startOfDay();
            // Clamp end to today if it's the current week
            if ($i === 0) $end = $today;
            $starts[] = $start;
            $ends[]   = $end;
        }

        $rows = [];
        $totalApproved = 0;
        $totalRejected = 0;
        $totalRevenue = 0;
        $maxCount = 0;

        for ($i = 0; $i < $weeksBack; $i++) {
            $weekStart = $starts[$i];
            $weekEnd   = $ends[$i];

            $approvedCount = SubscriptionPayment::approved()
                ->whereBetween('created_at', [$weekStart, $weekEnd])
                ->count();

            $rejectedCount = SubscriptionPayment::rejected()
                ->whereBetween('created_at', [$weekStart, $weekEnd])
                ->count();

            $revenue = SubscriptionPayment::approved()
                ->whereBetween('created_at', [$weekStart, $weekEnd])
                ->sum('amount');

            $label = $weekStart->format('M d') . ' — ' . $weekEnd->format('M d');

            $rows[] = [
                'label'    => $label,
                'approved' => (int) $approvedCount,
                'rejected' => (int) $rejectedCount,
                'revenue'  => round((float) $revenue, 2),
            ];

            $totalApproved += $approvedCount;
            $totalRejected += $rejectedCount;
            $totalRevenue += $revenue;
            $maxCount = max($maxCount, $approvedCount + $rejectedCount);
        }

        $barWidth = 15;

        $message = "📅 <b>Monthly Payment Summary</b>\n" .
            "Period: {$rows[0]['label']} — {$rows[3]['label']}\n\n" .
            "━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n" .
            "<b>Weekly Breakdown (Approved vs Rejected)</b>\n\n";

        foreach ($rows as $row) {
            $total = $row['approved'] + $row['rejected'];
            $approvedLen = $maxCount > 0 ? (int) round(($row['approved'] / max($total, 1)) * $barWidth) : 0;
            $rejectedLen = $maxCount > 0 ? (int) round(($row['rejected'] / max($total, 1)) * $barWidth) : 0;

            // Ensure at least 1 block when there are counts
            if ($total > 0 && $approvedLen === 0 && $row['approved'] > 0) $approvedLen = 1;
            if ($total > 0 && $rejectedLen === 0 && $row['rejected'] > 0) $rejectedLen = 1;

            $approvedBar = str_repeat('🟩', $approvedLen);
            $rejectedBar = str_repeat('🟥', $rejectedLen);

            $message .= "<b>{$row['label']}</b>\n" .
                "{$approvedBar} ✅{$row['approved']} {$rejectedBar} ❌{$row['rejected']}\n" .
                "💰 ETB " . number_format($row['revenue'], 0) . "\n\n";
        }

        $message .= "━━━━━━━━━━━━━━━━━━━━━━━━━━\n\n" .
            "📊 <b>Totals (4 Weeks)</b>\n" .
            "✅ Approved: {$totalApproved}\n" .
            "❌ Rejected: {$totalRejected}\n" .
            "💰 Revenue: ETB " . number_format($totalRevenue, 2) . "\n" .
            "📈 Approval Rate: " . (
                ($totalApproved + $totalRejected) > 0
                    ? round(($totalApproved / ($totalApproved + $totalRejected)) * 100, 1) . '%'
                    : 'N/A'
            );

        try {
            $telegramService->notifyAdmins($message);
            return $this->successResponse([
                'period_start' => $rows[0]['label'],
                'period_end' => $rows[3]['label'],
                'weekly_data' => $rows,
                'totals' => [
                    'approved' => $totalApproved,
                    'rejected' => $totalRejected,
                    'revenue' => round($totalRevenue, 2),
                    'approval_rate' => ($totalApproved + $totalRejected) > 0
                        ? round(($totalApproved / ($totalApproved + $totalRejected)) * 100, 1)
                        : 0,
                ],
                'currency' => 'ETB',
            ], 'Monthly payment summary sent via Telegram.');
        } catch (\Exception $e) {
            \Log::error("Telegram monthly summary failed: " . $e->getMessage());
            return $this->errorResponse('Failed to send Telegram monthly summary: ' . $e->getMessage(), 500);
        }
    }

    // ──────────────────────────────────────────────────
    // Private Helpers
    // ──────────────────────────────────────────────────

    /**
     * Format a payment for the student-facing response.
     */
    private function formatPaymentForStudent(SubscriptionPayment $payment): array
    {
        return [
            'id'                   => $payment->id,
            'status'               => $payment->status,
            'status_label'         => $payment->status_label,
            'amount'               => (float) $payment->amount,
            'plan_name'            => $payment->plan_name ?? $payment->plan?->name,
            'payment_method'       => $payment->payment_method,
            'transaction_id'       => $payment->transaction_id,
            'payment_date'         => $payment->payment_date?->format('M d, Y'),
            'submitted_at'         => $payment->created_at?->format('M d, Y h:i A'),
            'admin_note'           => $payment->admin_note,
            'rejection_reason_label' => $payment->rejection_reason_label,
            'screenshot_url'       => $payment->screenshot_url,
            // Subscription details (after approval)
            'premium_until'        => $payment->isApproved() && $payment->approved_at && $payment->plan
                ? $payment->approved_at->addDays($payment->plan->duration_days)->format('M d, Y')
                : null,
        ];
    }
}
