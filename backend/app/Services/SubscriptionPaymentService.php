<?php

namespace App\Services;

use App\Models\ApprovedPayment;
use App\Models\Notification;
use App\Models\PaymentAuditLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Notifications\PaymentApprovedNotification;
use App\Services\TelegramService;
use App\Notifications\PaymentRejectedNotification;
use App\Notifications\PaymentReUploadRequestedNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SubscriptionPaymentService
{
    // ──────────────────────────────────────────────────
    // Student: Create Payment
    // ──────────────────────────────────────────────────

    public function createPayment(User $user, array $data): SubscriptionPayment
    {
        $plan = Plan::findOrFail($data['plan_id']);

        // Build insert data with only columns that exist in the table
        $insertData = [
            'user_id'    => $user->id,
            'plan_id'    => $plan->id,
            'amount'     => $data['amount'] ?? $plan->price,
            'screenshot' => $data['screenshot'] ?? null,
            'status'     => 'pending',
        ];

        // Add optional columns only if they exist in the table.
        // NOTE: Schema::getColumnNames() is MySQL-only and throws a PHP Error
        // (not an Exception) on SQLite — use hasColumn(), which works on every
        // driver, so the student flow runs identically in tests and production.
        $optionalFields = [
            'plan_name'           => $plan->name,
            'plan_price'          => $plan->price,
            'payment_account_id'  => $data['payment_account_id'] ?? null,
            'payment_method'      => $data['payment_method'] ?? null,
            'transaction_id'      => $data['transaction_id'] ?? null,
            'notes'               => $data['notes'] ?? null,
            'payment_date'        => $data['payment_date'] ?? null,
            'receipt_uploaded_at' => now()->toDateTimeString(),
        ];

        foreach ($optionalFields as $column => $value) {
            if (\Illuminate\Support\Facades\Schema::hasColumn('subscription_payments', $column)) {
                $insertData[$column] = $value;
            }
        }

        $payment = SubscriptionPayment::create($insertData);

        // Write audit log (non-critical)
        try {
            PaymentAuditLog::record($payment, 'submitted', $user, 'student', [
                'old_status' => null,
                'new_status' => 'pending',
                'notes'      => "Payment submitted for plan: {$plan->name} ({$plan->price} ETB)",
                'plan_id'    => $plan->id,
                'amount'     => $payment->amount,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to write payment audit log: ' . $e->getMessage());
        }

        // Notify all admins in-app (non-critical)
        $this->notifyAdminsInApp($payment, $user);

        return $payment;
    }

    /**
     * Submit (or re-submit) payment proof for a plan — the SINGLE source of
     * truth for the student submission flow shared by the V1 and legacy APIs.
     *
     * If the student already has an OPEN request (pending / re_upload_requested)
     * for the same plan, the proof is attached to it (reuse); otherwise a fresh
     * payment request is created. Approved/rejected payments are never matched,
     * so renewals create a new request.
     *
     * @param  User    $user            The student submitting the proof.
     * @param  array   $data            plan_id, amount, transaction_id,
     *                                  payment_method, payment_date, notes,
     *                                  payment_account_id (all optional except
     *                                  plan_id/amount).
     * @param  string  $screenshotPath  Stored public-disk path of the receipt.
     */
    public function submitPaymentProof(User $user, array $data, string $screenshotPath): SubscriptionPayment
    {
        // Run the reuse-or-create decision inside a transaction with a row lock
        // (SELECT ... FOR UPDATE) so two parallel submit-proof requests cannot
        // both see "no open request" and both insert. The partial unique index
        // on (user_id, plan_id) for open statuses is the DB-level backstop that
        // makes a duplicate impossible even if the lock were bypassed.
        // (lockForUpdate() is a no-op on SQLite, which is fine — the partial
        // unique index still enforces the invariant there.)
        return DB::transaction(function () use ($user, $data, $screenshotPath) {
            $plan = Plan::where('is_active', true)->findOrFail($data['plan_id']);

            $existingPending = SubscriptionPayment::where('user_id', $user->id)
                ->where('plan_id', $plan->id)
                ->whereIn('status', ['pending', 're_upload_requested'])
                ->lockForUpdate()
                ->latest()
                ->first();

            $transactionId = $data['transaction_id'] ?? 'MANUAL-' . $user->id . '-' . now()->timestamp;
            $paymentMethod = $data['payment_method'] ?? 'Manual';

            if ($existingPending) {
                $oldStatus = $existingPending->status;

                $updateFields = [
                    'payment_account_id'  => $data['payment_account_id'] ?? null,
                    'amount'              => $data['amount'],
                    'transaction_id'      => $transactionId,
                    'payment_method'      => $paymentMethod,
                    'screenshot'          => $screenshotPath,
                    'payment_date'        => $data['payment_date'] ?? null,
                    'notes'               => $data['notes'] ?? null,
                    'status'              => 'pending',
                    // Clear any prior admin note (e.g. from a re-upload request)
                    // so the student's dashboard shows a clean, current state.
                    'admin_note'          => null,
                    'receipt_uploaded_at' => now(),
                ];

                $filteredUpdate = [];
                foreach ($updateFields as $column => $value) {
                    if (\Illuminate\Support\Facades\Schema::hasColumn('subscription_payments', $column)) {
                        $filteredUpdate[$column] = $value;
                    }
                }

                $existingPending->update($filteredUpdate);

                $payment = $existingPending->fresh();

                // Keep the audit trail complete: a receipt attached to an already
                // open request is recorded as a re-upload so the daily Telegram
                // "Submissions" count (event=submitted) is not inflated.
                try {
                    PaymentAuditLog::record($payment, 're_uploaded', $user, 'student', [
                        'old_status' => $oldStatus,
                        'new_status' => 'pending',
                        'notes'      => "Receipt attached to open payment request #{$payment->id}",
                        'plan_id'    => $plan->id,
                        'amount'     => $payment->amount,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Failed to write payment audit log on re-attach: ' . $e->getMessage());
                }

                return $payment;
            }

            return $this->createPayment($user, array_merge($data, [
                'transaction_id' => $transactionId,
                'payment_method' => $paymentMethod,
                'screenshot'     => $screenshotPath,
            ]));
        });
    }

    /**
     * Initiate a payment for a plan — idempotent and race-safe.
     *
     * If the student already has an OPEN request (pending / re_upload_requested)
     * for the same plan, the existing request is returned instead of creating a
     * second one (the partial unique index would reject a duplicate anyway).
     * The lookup runs under a row lock so parallel initiates can never both
     * insert.
     */
    public function initiatePayment(User $user, int $planId, ?int $paymentAccountId = null): SubscriptionPayment
    {
        return DB::transaction(function () use ($user, $planId, $paymentAccountId) {
            $plan = Plan::findOrFail($planId);

            $existing = SubscriptionPayment::where('user_id', $user->id)
                ->where('plan_id', $plan->id)
                ->whereIn('status', ['pending', 're_upload_requested'])
                ->lockForUpdate()
                ->latest()
                ->first();

            if ($existing) {
                return $existing;
            }

            return $this->createPayment($user, [
                'plan_id'            => $plan->id,
                'payment_account_id' => $paymentAccountId,
            ]);
        });
    }

    // ──────────────────────────────────────────────────
    // Admin: Approve Payment
    // ──────────────────────────────────────────────────

    public function approvePayment(int $paymentId, User $admin): SubscriptionPayment
    {
        DB::beginTransaction();
        try {
            $payment = SubscriptionPayment::with('plan', 'user')->findOrFail($paymentId);

            // Fix: allow approving both pending and re_upload_requested payments
            if (!$payment->isActionable()) {
                throw new \Exception('Payment can only be approved when status is pending or re-upload-requested.');
            }

            // Resolve relationships safely in case FK pointers are broken or un-hydrated
            $user = $payment->user ?? User::find($payment->user_id);
            if (!$user) {
                throw new \Exception("User associated with payment #{$paymentId} not found.");
            }

            $plan = $payment->plan ?? Plan::find($payment->plan_id);
            if (!$plan) {
                throw new \Exception("Plan associated with payment #{$paymentId} not found.");
            }

            // Guard: cannot approve free plans
            $checkAmount = $payment->plan_price ?? $payment->amount ?? $plan->price ?? 0;
            if ((float) $checkAmount <= 0) {
                throw new \Exception('Cannot approve payment for a free plan.');
            }

            $oldStatus = $payment->status;
            $durationDays = (int) ($plan->duration_days ?? 30);
            $startDate = now();
            $endDate   = now()->addDays($durationDays);

            $payment->update([
                'status'      => 'approved',
                'admin_id'    => $admin?->id,
                'approved_at' => now(),
            ]);

            // Create linked subscription safely checking schema columns
            $subscriptionData = [
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'status'  => 'active',
            ];

            if (\Illuminate\Support\Facades\Schema::hasColumn('subscriptions', 'start_date')) {
                $subscriptionData['start_date'] = $startDate;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('subscriptions', 'starts_at')) {
                $subscriptionData['starts_at'] = $startDate;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('subscriptions', 'end_date')) {
                $subscriptionData['end_date'] = $endDate;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('subscriptions', 'expires_at')) {
                $subscriptionData['expires_at'] = $endDate;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('subscriptions', 'source')) {
                $subscriptionData['source'] = 'payment';
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('subscriptions', 'created_by')) {
                $subscriptionData['created_by'] = $admin?->id;
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('subscriptions', 'subscription_payment_id')) {
                $subscriptionData['subscription_payment_id'] = $payment->id;
            }

            $subscription = Subscription::create($subscriptionData);

            // Create approved payment record (single source of truth for revenue) if table exists
            if (\Illuminate\Support\Facades\Schema::hasTable('approved_payments')) {
                try {
                    $approvedData = [
                        'payment_request_id' => $payment->id,
                        'user_id'            => $user->id,
                        'subscription_id'    => $subscription?->id,
                        'plan_id'            => $plan->id,
                        'amount'             => $payment->amount ?? $plan->price ?? 0,
                        'payment_method'     => $payment->payment_method,
                        'transaction_id'     => $payment->transaction_id,
                        'approved_by'        => $admin?->id,
                        'approved_at'        => now(),
                        'plan_name'          => $plan->name ?? $payment->plan_name ?? 'Premium Plan',
                        'plan_price'         => $plan->price ?? $payment->plan_price ?? 0,
                    ];
                    $filteredApproved = [];
                    foreach ($approvedData as $col => $val) {
                        if (\Illuminate\Support\Facades\Schema::hasColumn('approved_payments', $col)) {
                            $filteredApproved[$col] = $val;
                        }
                    }
                    ApprovedPayment::create($filteredApproved);
                } catch (\Throwable $e) {
                    Log::error('Failed to create approved_payments record: ' . $e->getMessage());
                }
            }

            // Activate premium on user safely
            try {
                $user->activatePremium($durationDays);
            } catch (\Throwable $e) {
                Log::error('activatePremium failed: ' . $e->getMessage());
                $user->update([
                    'is_premium' => true,
                    'premium_expires_at' => $endDate,
                ]);
            }

            DB::commit();

            // Reload relationships (non-critical - must never 500 a successful approval)
            try {
                $payment->load('user', 'plan', 'admin', 'paymentAccount');
            } catch (\Throwable $e) {
                Log::error('Failed to reload payment relationships (approved): ' . $e->getMessage());
            }

            // Audit log (non-critical - must never 500 a successful approval)
            try {
                PaymentAuditLog::record($payment, 'approved', $admin, 'admin', [
                    'old_status'    => $oldStatus,
                    'new_status'    => 'approved',
                    'notes'         => "Approved by {$admin?->name}. Premium activated until {$endDate->format('Y-m-d')}.",
                    'plan_id'       => $plan->id,
                    'duration_days' => $durationDays,
                    'premium_until' => $endDate->toISOString(),
                ]);
            } catch (\Throwable $e) {
                Log::error('Failed to write payment audit log (approved): ' . $e->getMessage());
            }

            // Notify student
            try {
                $user->notify(new PaymentApprovedNotification($payment));
            } catch (\Throwable $e) {
                Log::error('Failed to send payment approved notification: ' . $e->getMessage());
            }

            return $payment;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    // ──────────────────────────────────────────────────
    // Admin: Reject Payment
    // ──────────────────────────────────────────────────

    public function rejectPayment(int $paymentId, User $admin, ?string $reason = null, ?string $rejectionReason = null): SubscriptionPayment
    {
        $payment = SubscriptionPayment::findOrFail($paymentId);

        if (!$payment->isActionable()) {
            throw new \Exception('Payment can only be rejected when status is pending or re-upload-requested.');
        }

        $oldStatus = $payment->status;

        $payment->update([
            'status'           => 'rejected',
            'admin_id'         => $admin->id,
            'admin_note'       => $reason,
            'rejection_reason' => $rejectionReason,
        ]);

        try {
            $payment->load('user', 'plan', 'admin');
        } catch (\Throwable $e) {
            Log::error('Failed to reload payment relationships (rejected): ' . $e->getMessage());
        }

        // Audit log (non-critical - must never 500 a successful rejection)
        try {
            PaymentAuditLog::record($payment, 'rejected', $admin, 'admin', [
                'old_status'       => $oldStatus,
                'new_status'       => 'rejected',
                'notes'            => $reason,
                'rejection_reason' => $rejectionReason,
                'rejection_label'  => SubscriptionPayment::REJECTION_REASONS[$rejectionReason] ?? null,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to write payment audit log (rejected): ' . $e->getMessage());
        }

        // Notify student
        try {
            $payment->user->notify(new PaymentRejectedNotification($payment));
        } catch (\Throwable $e) {
            Log::error('Failed to send payment rejected notification: ' . $e->getMessage());
        }

        return $payment;
    }

    // ──────────────────────────────────────────────────
    // Admin: Request Re-upload
    // ──────────────────────────────────────────────────

    public function requestReUpload(int $paymentId, User $admin, string $reason, ?TelegramService $telegramService = null): SubscriptionPayment
    {
        $payment = SubscriptionPayment::with('plan', 'user')->findOrFail($paymentId);

        if (!$payment->isActionable()) {
            throw new \Exception('Can only request re-upload for pending or previously re-upload-requested payments.');
        }

        $oldStatus = $payment->status;

        $payment->update([
            'status'    => 're_upload_requested',
            'admin_id'  => $admin->id,
            'admin_note' => $reason,
        ]);

        try {
            $payment->load('user', 'plan', 'admin');
        } catch (\Throwable $e) {
            Log::error('Failed to reload payment relationships (re_upload_requested): ' . $e->getMessage());
        }

        // Audit log (non-critical - must never 500 a successful re-upload request)
        try {
            PaymentAuditLog::record($payment, 're_upload_requested', $admin, 'admin', [
                'old_status' => $oldStatus,
                'new_status' => 're_upload_requested',
                'notes'      => $reason,
            ]);
        } catch (\Throwable $e) {
            Log::error('Failed to write payment audit log (re_upload_requested): ' . $e->getMessage());
        }

        // Notify student
        try {
            $payment->user->notify(new PaymentReUploadRequestedNotification($payment));
        } catch (\Throwable $e) {
            Log::error('Failed to send re-upload notification: ' . $e->getMessage());
        }

        // Telegram notification (belt-and-suspenders with controller-level notification)
        if ($telegramService) {
            try {
                $telegramService->notifyAdmins(
                    "📎 <b>Re-upload Requested</b>\n\n" .
                    "User: {$payment->user->name}\n" .
                    "Plan: {$payment->plan->name}\n" .
                    "Amount: {$payment->amount} ETB\n" .
                    "Reason: {$reason}\n" .
                    "Admin: {$admin->name}\n" .
                    "\nAwaiting clearer receipt from student."
                );
            } catch (\Throwable $e) {
                Log::error("Telegram notification failed (service): " . $e->getMessage());
            }
        }

        return $payment;
    }

    // ──────────────────────────────────────────────────
    // Student: Re-upload Receipt
    // ──────────────────────────────────────────────────

    public function reUploadPayment(int $paymentId, User $user, array $data): SubscriptionPayment
    {
        $payment = SubscriptionPayment::findOrFail($paymentId);

        if ($payment->user_id !== $user->id) {
            throw new \Exception('You can only re-upload to your own payment request.');
        }

        if ($payment->status !== 're_upload_requested') {
            throw new \Exception('This payment request is not awaiting re-upload.');
        }

        $updateData = [
            'status'              => 'pending',
            'receipt_uploaded_at' => now(),
            'admin_note'          => null,
            // Preserve old screenshot for audit
            'previous_screenshot' => $payment->screenshot,
        ];

        if (isset($data['screenshot'])) {
            $updateData['screenshot'] = $data['screenshot'];
        }
        if (isset($data['transaction_id'])) {
            $updateData['transaction_id'] = $data['transaction_id'];
        }
        if (isset($data['payment_method'])) {
            $updateData['payment_method'] = $data['payment_method'];
        }
        if (isset($data['notes'])) {
            $updateData['notes'] = $data['notes'];
        }
        if (isset($data['payment_date'])) {
            $updateData['payment_date'] = $data['payment_date'];
        }

        $payment->update($updateData);

        // Audit log
        PaymentAuditLog::record($payment, 're_uploaded', $user, 'student', [
            'old_status'          => 're_upload_requested',
            'new_status'          => 'pending',
            'notes'               => 'Student re-uploaded receipt. Now pending verification.',
            'previous_screenshot' => $payment->previous_screenshot,
        ]);

        // Notify admins in-app about re-upload
        $this->notifyAdminsInApp($payment, $user, 'Receipt re-uploaded by student');

        return $payment->load('plan', 'paymentAccount');
    }

    // ──────────────────────────────────────────────────
    // Queries
    // ──────────────────────────────────────────────────

    public function getUserPaymentHistory(User $user, int $perPage = 15)
    {
        return SubscriptionPayment::with('plan', 'admin', 'paymentAccount')
            ->where('user_id', $user->id)
            ->latest()
            ->paginate($perPage);
    }

    /**
     * Get the student's latest open (pending or re_upload_requested) payment.
     */
    public function getUserPendingPayment(User $user): ?SubscriptionPayment
    {
        return SubscriptionPayment::with('plan', 'paymentAccount')
            ->where('user_id', $user->id)
            ->whereIn('status', ['pending', 're_upload_requested'])
            ->latest()
            ->first();
    }

    public function getPendingPayments()
    {
        return SubscriptionPayment::with('user', 'plan', 'paymentAccount')
            ->pending()
            ->latest()
            ->get();
    }

    public function getPaymentDetails(int $paymentId): SubscriptionPayment
    {
        return SubscriptionPayment::with([
            'user',
            'plan',
            'admin',
            'paymentAccount',
            'auditLogs.actor',
        ])->findOrFail($paymentId);
    }

    public function getAuditLog(int $paymentId): \Illuminate\Database\Eloquent\Collection
    {
        return PaymentAuditLog::with('actor')
            ->forPayment($paymentId)
            ->orderBy('created_at', 'asc')
            ->get();
    }

    // ──────────────────────────────────────────────────
    // Reports
    // ──────────────────────────────────────────────────

    public function getReports(): array
    {
        $now           = now();
        $startOfMonth  = $now->copy()->startOfMonth();
        $endOfMonth    = $now->copy()->endOfMonth();
        $startOfYear   = $now->copy()->startOfYear();

        $pendingCount    = SubscriptionPayment::pending()->count();
        $approvedCount   = SubscriptionPayment::approved()->count();
        $rejectedCount   = SubscriptionPayment::rejected()->count();
        $reUploadCount   = SubscriptionPayment::reUploadRequested()->count();

        $monthlyRevenue = SubscriptionPayment::approved()
            ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        $yearlyRevenue = SubscriptionPayment::approved()
            ->whereBetween('created_at', [$startOfYear, $now])
            ->sum('amount');

        $totalRevenue = SubscriptionPayment::approved()->sum('amount');

        // Revenue by month (last 6 months)
        $byMonth = [];
        for ($i = 5; $i >= 0; $i--) {
            $month      = Carbon::now()->subMonths($i);
            $monthStart = $month->copy()->startOfMonth();
            $monthEnd   = $month->copy()->endOfMonth();

            $monthRevenue  = SubscriptionPayment::approved()
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->sum('amount');

            $monthApproved = SubscriptionPayment::approved()
                ->whereBetween('created_at', [$monthStart, $monthEnd])
                ->count();

            $byMonth[] = [
                'month'          => $month->format('M'),
                'year'           => $month->year,
                'revenue'        => round($monthRevenue, 2),
                'approved_count' => $monthApproved,
            ];
        }

        // Payment method distribution
        $paymentMethodDistribution = SubscriptionPayment::select('payment_method', DB::raw('count(*) as count'))
            ->whereNotNull('payment_method')
            ->groupBy('payment_method')
            ->get();

        // Popular plans
        $popularPlans = Plan::withCount('subscriptions')
            ->orderBy('subscriptions_count', 'desc')
            ->get()
            ->map(fn($plan) => [
                'id'                  => $plan->id,
                'name'                => $plan->name,
                'subscriptions_count' => $plan->subscriptions_count,
            ]);

        $approvalRate = ($approvedCount + $rejectedCount) > 0
            ? round(($approvedCount / ($approvedCount + $rejectedCount)) * 100, 1)
            : 0;

        return [
            'summary' => [
                'pending_payments'   => $pendingCount,
                'approved_payments'  => $approvedCount,
                'rejected_payments'  => $rejectedCount,
                're_upload_requested' => $reUploadCount,
                'monthly_revenue'    => round($monthlyRevenue, 2),
                'yearly_revenue'     => round($yearlyRevenue, 2),
                'total_revenue'      => round($totalRevenue, 2),
                'approval_rate'      => $approvalRate,
                'currency'           => 'ETB',
            ],
            'by_month'                    => $byMonth,
            'payment_method_distribution' => $paymentMethodDistribution,
            'popular_plans'               => $popularPlans,
        ];
    }

    // ──────────────────────────────────────────────────
    // Internal Helpers
    // ──────────────────────────────────────────────────

    /**
     * Send an in-app notification to all admin users when a payment is submitted or re-uploaded.
     */
    private function notifyAdminsInApp(SubscriptionPayment $payment, User $student, string $eventLabel = 'New Payment Submitted'): void
    {
        try {
            $admins = User::whereHas('role', fn($q) => $q->where('slug', 'admin'))
                ->orWhere('role', 'admin')
                ->get();

            foreach ($admins as $admin) {
                Notification::create([
                    'user_id' => $admin->id,
                    'title'   => "🔔 {$eventLabel}",
                    'message' => "Student {$student->name} submitted a payment of {$payment->amount} ETB for the {$payment->plan_name} plan. Payment ID: #{$payment->id}",
                    'type'    => 'payment_submitted',
                    'is_read' => false,
                    'data'    => [
                        'payment_id'   => $payment->id,
                        'student_id'   => $student->id,
                        'student_name' => $student->name,
                        'amount'       => $payment->amount,
                        'plan_name'    => $payment->plan_name,
                        'url'          => "/admin/payments/{$payment->id}",
                    ],
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('Failed to notify admins in-app: ' . $e->getMessage());
        }
    }

    // Kept for backward compatibility
    public function activatePremium(User $user, Plan $plan): void
    {
        $user->activatePremium($plan->duration_days);
    }
}
