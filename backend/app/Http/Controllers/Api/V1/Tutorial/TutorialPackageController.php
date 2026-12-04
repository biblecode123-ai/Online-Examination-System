<?php

namespace App\Http\Controllers\Api\V1\Tutorial;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\EntitlementService;
use App\Services\Payment\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tutorial Package — a department-focused subscription plan.
 *
 * Reuses the existing payment + subscription architecture end to end:
 * eligibility is enforced server-side, the authoritative price always comes
 * from the `plans` row, and purchase simply initiates the standard manual
 * payment flow (proof → admin approval → subscription activation).
 */
class TutorialPackageController extends BaseController
{
    /** Plan name that identifies the Tutorial Package (never an id). */
    private const PLAN_NAME = 'Tutorial Package';

    public function __construct(private PaymentService $payments)
    {
    }

    private function resolvePlan(): ?Plan
    {
        // The plan may be seeded as "Tutorial Package" or simply "Tutorial"
        // (Finance\PlanSeeder). Prefer the exact name when both exist.
        return Plan::where('is_active', true)
            ->where(function ($q) {
                $q->where('name', self::PLAN_NAME)->orWhere('name', 'Tutorial');
            })
            ->orderByRaw("CASE WHEN name = 'Tutorial Package' THEN 0 ELSE 1 END")
            ->first();
    }

    /**
     * What the student needs before purchase: valid account + phone number +
     * department. Missing items only are flagged so the UI can show an
     * accurate checklist.
     */
    private function eligibility(User $user): array
    {
        $phoneOk = filled(trim((string) $user->phone_number));
        $deptOk  = filled($user->department_id)
            && \App\Models\Department::whereKey($user->department_id)->exists();

        return [
            'has_phone'      => $phoneOk,
            'has_department' => $deptOk,
            'eligible'       => $phoneOk && $deptOk,
            'missing'        => array_values(array_filter([
                $phoneOk ? null : 'phone_number',
                $deptOk ? null : 'department',
            ])),
        ];
    }

    /**
     * The student's open (pending / re-upload-requested) Tutorial Package payment.
     */
    private function openPayment(User $user, int $planId): ?SubscriptionPayment
    {
        return SubscriptionPayment::where('user_id', $user->id)
            ->where('plan_id', $planId)
            ->whereIn('status', ['pending', 're_upload_requested'])
            ->latest()
            ->first();
    }

    /**
     * GET /tutorial-package
     *
     * Everything the package page and dashboard card need: plan (authoritative
     * price), eligibility checklist, department name, and current state
     * (active subscription / pending payment / expired / not purchased).
     */
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();
        $plan = $this->resolvePlan();

        if (! $plan) {
            return $this->errorResponse('Tutorial Package is not available yet. Please check back soon.', 404);
        }

        $department   = $user->department_id ? \App\Models\Department::find($user->department_id) : null;
        $subscription = $user->activeSubscription();

        $isTutorialSub = $subscription
            && $subscription->plan_id === $plan->id;

        // A pending payment must belong to this user AND this plan.
        $pendingPayment = $this->openPayment($user, $plan->id);

        $state = 'not_purchased';
        if ($isTutorialSub) {
            $state = 'active';
        } elseif ($pendingPayment) {
            $state = 'pending';
        } elseif ($subscription && $subscription->plan) {
            // Holds some other plan — still not a tutorial subscriber.
            $state = 'not_purchased';
        }

        return $this->successResponse([
            'plan' => [
                'id'            => $plan->id,
                'name'          => $plan->name,
                'price'         => $plan->price,
                'currency'      => 'ETB',
                'duration_days' => $plan->duration_days,
                'description'   => $plan->description,
                'is_active'     => $plan->is_active,
            ],
            'eligibility' => $this->eligibility($user),
            'department'  => $department ? ['id' => $department->id, 'name' => $department->name] : null,
            'state'       => $state,
            'subscription' => $isTutorialSub && $subscription ? [
                'id'         => $subscription->id,
                'status'     => $subscription->status,
                'start_date' => optional($subscription->start_date)->toIso8601String(),
                'end_date'   => optional($subscription->end_date)->toIso8601String(),
            ] : null,
            'pending_payment' => $pendingPayment ? [
                'id'     => $pendingPayment->id,
                'status' => $pendingPayment->status,
                'amount' => $pendingPayment->amount,
            ] : null,
        ]);
    }

    /**
     * POST /tutorial-package/purchase
     *
     * Backend-enforced gate (the frontend checklist is cosmetic):
     *   authenticated student + phone + valid department + active plan.
     * Price is resolved from the plan row — the client cannot send an amount.
     * Duplicate purchase and duplicate open payments are rejected here and
     * also structurally impossible in the payment core.
     */
    public function purchase(Request $request): JsonResponse
    {
        $user = $request->user();
        $plan = $this->resolvePlan();

        if (! $plan) {
            return $this->errorResponse('Tutorial Package is not available.', 404);
        }

        $eligibility = $this->eligibility($user);
        if (! $eligibility['eligible']) {
            return $this->errorResponse('Complete your profile before purchasing the Tutorial Package.', 422, [
                'missing'       => $eligibility['missing'],
                'has_phone'     => $eligibility['has_phone'],
                'has_department' => $eligibility['has_department'],
            ]);
        }

        // Duplicate active subscription guard (existing students unaffected —
        // they simply keep using /payments/initiate for their own plan).
        $existingTutorialSub = Subscription::where('user_id', $user->id)
            ->where('plan_id', $plan->id)
            ->where('status', 'active')
            ->where('end_date', '>', now())
            ->first();

        if ($existingTutorialSub) {
            return $this->errorResponse('You already have an active Tutorial Package.', 409, [
                'subscription' => [
                    'id'       => $existingTutorialSub->id,
                    'end_date' => optional($existingTutorialSub->end_date)->toIso8601String(),
                ],
            ]);
        }

        // Delegate to the existing race-safe, idempotent initiate flow.
        $payment = $this->payments->initiate($plan->id, $user);

        return $this->successResponse([
            'message' => 'Payment request created. Upload your payment proof to continue.',
            'payment' => [
                'id'     => $payment['payment']->id,
                'status' => $payment['payment']->status,
                'amount' => $payment['payment']->amount,
            ],
            'plan' => [
                'id'    => $plan->id,
                'name'  => $plan->name,
                'price' => $plan->price,
            ],
        ], 'Tutorial Package payment initiated.');
    }

    /**
     * GET /tutorial-package/department-exams
     *
     * Department is resolved ONLY from the authenticated user (never from a
     * request parameter) so a student cannot pull another department's scoped
     * content. Existing authorization rules are untouched: the audience filter
     * still hides premium/tutorial content the user cannot access.
     */
    public function departmentExams(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! filled($user->department_id)) {
            return $this->successResponse([
                'department' => null,
                'reason'     => 'no_department',
                'data'       => [],
            ], 'Add a department to your profile to see your department exams.');
        }

        $department = \App\Models\Department::find($user->department_id);
        if (! $department) {
            return $this->successResponse([
                'department' => null,
                'reason'     => 'invalid_department',
                'data'       => [],
            ]);
        }

        $query = Exam::with(['category', 'department', 'course'])
            ->withCount(['questions as total_questions_count', 'questions as questions_count'])
            ->where('department_id', $user->department_id)
            ->where('is_active', true)
            ->orderBy('created_at', 'desc');

        // Same authorization as every other exam listing.
        EntitlementService::applyAudienceFilter($query, $user);

        $exams = $query->paginate($request->integer('per_page', 12));

        return response()->json([
            'success'    => true,
            'department' => ['id' => $department->id, 'name' => $department->name],
            'data'       => $exams->items(),
            'meta'       => [
                'current_page' => $exams->currentPage(),
                'last_page'    => $exams->lastPage(),
                'per_page'     => $exams->perPage(),
                'total'        => $exams->total(),
            ],
        ]);
    }
}
