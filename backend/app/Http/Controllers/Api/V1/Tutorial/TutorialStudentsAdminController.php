<?php

namespace App\Http\Controllers\Api\V1\Tutorial;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin (CMS) side of the Tutorial Package — everything is DERIVED from the
 * existing subscriptions/payments; no separate tutorial data store exists.
 *
 * A "Tutorial Student" = a user with any subscription/payment history on the
 * Tutorial Package plan. The active-state flag distinguishes current vs
 * expired/pending so the CMS table can show accurate statuses.
 */
class TutorialStudentsAdminController extends BaseController
{
    private const PLAN_NAME = 'Tutorial Package';

    private function tutorialPlanId(): ?int
    {
        // Matches either "Tutorial Package" or the Finance\PlanSeeder name "Tutorial".
        return optional(
            Plan::where(function ($q) {
                $q->where('name', self::PLAN_NAME)->orWhere('name', 'Tutorial');
            })->orderByRaw("CASE WHEN name = 'Tutorial Package' THEN 0 ELSE 1 END")->first()
        )->id;
    }

    /**
     * GET /admin/tutorial-students
     *
     * Query params: page, per_page, department_id, search, status
     *   status: active | pending | expired | all (default all)
     */
    public function index(Request $request): JsonResponse
    {
        $planId = $this->tutorialPlanId();
        if (! $planId) {
            return $this->successResponse(['data' => [], 'total' => 0], 'Tutorial Package plan not configured yet.');
        }

        $perPage = min(max($request->integer('per_page', 15), 1), 100);

        // Users who ever had a Tutorial-Package subscription OR an open/approved payment.
        $query = User::query()
            ->where(function ($q) use ($planId) {
                $q->whereHas('subscriptions', fn ($s) => $s->where('plan_id', $planId))
                  ->orWhereHas('subscriptionPayments', fn ($p) => $p->where('plan_id', $planId));
            })
            ->with([
                'department:id,name',
                // Only the Tutorial-related rows, latest first.
                'subscriptions' => fn ($s) => $s->where('plan_id', $planId)
                    ->orderBy('start_date', 'desc'),
                'subscriptionPayments' => fn ($p) => $p->where('plan_id', $planId)
                    ->whereIn('status', ['pending', 're_upload_requested', 'approved', 'rejected'])
                    ->orderBy('created_at', 'desc'),
            ])
            ->withCount(['subscriptions as tutorial_subscription_count' => fn ($s) => $s->where('plan_id', $planId)]);

        if ($request->filled('department_id')) {
            $query->where('department_id', $request->integer('department_id'));
        }

        if ($request->filled('search')) {
            $term = '%'.$request->string('search')->trim().'%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                  ->orWhere('email', 'like', $term)
                  ->orWhere('phone_number', 'like', $term);
            });
        }

        $users = $query->orderBy('created_at', 'desc')->paginate($perPage);

        $now = now();
        $items = collect($users->items())->map(function (User $user) use ($now) {
            $subs    = $user->subscriptions;
            $payments = $user->subscriptionPayments;

            $activeSub = $subs->first(fn ($s) => $s->status === 'active' && $s->end_date > $now);
            $latestSub = $subs->first();

            $activePayment = $payments->first(fn ($p) => in_array($p->status, ['pending', 're_upload_requested'], true));
            $approvedPayment = $payments->first(fn ($p) => $p->status === 'approved');
            $latestPayment = $payments->first();

            // Precedence: active subscription > pending payment > expired/history.
            if ($activeSub) {
                $status = 'active';
            } elseif ($activePayment) {
                $status = 'pending';
            } else {
                $status = 'expired';
            }

            return [
                'id'           => $user->id,
                'name'         => $user->name,
                'email'        => $user->email,
                'phone_number' => $user->phone_number,
                'department'   => $user->department ? [
                    'id'   => $user->department->id,
                    'name' => $user->department->name,
                ] : null,
                'status'        => $status,
                'subscription'  => $latestSub ? [
                    'id'         => $latestSub->id,
                    'status'     => $latestSub->status,
                    'start_date' => optional($latestSub->start_date)->toDateString(),
                    'end_date'   => optional($latestSub->end_date)->toDateString(),
                    'is_current' => $activeSub && $activeSub->id === $latestSub->id,
                ] : null,
                'payment' => $latestPayment ? [
                    'id'       => $latestPayment->id,
                    'status'   => $latestPayment->status,
                    'amount'   => $latestPayment->amount,
                    'payment_date' => optional($latestPayment->payment_date ?? $latestPayment->created_at)->toDateString(),
                    'reference' => $latestPayment->transaction_id,
                ] : null,
            ];
        })->values();

        // Apply status filter AFTER computing derived status (small page size
        // keeps this cheap; counts come from a dedicated aggregate endpoint).
        $statusFilter = $request->string('status')->trim()->toString();
        if ($statusFilter && $statusFilter !== 'all') {
            $items = $items->filter(fn ($i) => $i['status'] === $statusFilter)->values();
        }

        return response()->json([
            'success' => true,
            'data'    => $items,
            'meta'    => [
                'current_page' => $users->currentPage(),
                'last_page'    => $users->lastPage(),
                'per_page'     => $perPage,
                'total'        => $users->total(),
            ],
        ]);
    }

    /**
     * GET /admin/tutorial-students/analytics
     *
     * Single DB aggregate pass — no browser-side computation.
     */
    public function analytics(): JsonResponse
    {
        $planId = $this->tutorialPlanId();
        if (! $planId) {
            return $this->successResponse([
                'totals' => ['tutorial_students' => 0, 'active' => 0, 'pending' => 0, 'expired' => 0, 'revenue' => 0],
                'departments' => [],
            ]);
        }

        $now = now();

        $tutorialStudentIds = User::query()
            ->where(function ($q) use ($planId) {
                $q->whereHas('subscriptions', fn ($s) => $s->where('plan_id', $planId))
                  ->orWhereHas('subscriptionPayments', fn ($p) => $p->where('plan_id', $planId));
            })
            ->pluck('id');

        $activeCount = Subscription::where('plan_id', $planId)
            ->where('status', 'active')->where('end_date', '>', $now)
            ->distinct('user_id')->count('user_id');

        $pendingCount = SubscriptionPayment::where('plan_id', $planId)
            ->whereIn('status', ['pending', 're_upload_requested'])
            ->distinct('user_id')->count('user_id');

        $revenue = SubscriptionPayment::where('plan_id', $planId)
            ->where('status', 'approved')
            ->sum('amount');

        $totalStudents = $tutorialStudentIds->count();
        $expiredCount = max($totalStudents - $activeCount - $pendingCount, 0);

        $byDepartment = User::query()
            ->whereIn('users.id', $tutorialStudentIds)
            ->join('departments', 'users.department_id', '=', 'departments.id')
            ->selectRaw('departments.id as department_id, departments.name as department_name, COUNT(DISTINCT users.id) as students')
            ->groupBy('departments.id', 'departments.name')
            ->orderByDesc('students')
            ->get()
            ->map(function ($row) use ($planId, $now) {
                $active = Subscription::where('plan_id', $planId)
                    ->where('status', 'active')->where('end_date', '>', $now)
                    ->whereIn('user_id', function ($q) use ($row) {
                        $q->select('id')->from('users')->where('department_id', $row->department_id);
                    })
                    ->distinct('user_id')->count('user_id');

                return [
                    'department_id'   => $row->department_id,
                    'department_name' => $row->department_name,
                    'students'        => (int) $row->students,
                    'active'          => $active,
                    'revenue'         => (float) SubscriptionPayment::where('plan_id', $planId)
                        ->where('status', 'approved')
                        ->whereIn('user_id', function ($q) use ($row) {
                            $q->select('id')->from('users')->where('department_id', $row->department_id);
                        })
                        ->sum('amount'),
                ];
            });

        return $this->successResponse([
            'totals' => [
                'tutorial_students' => $totalStudents,
                'active'            => $activeCount,
                'pending'            => $pendingCount,
                'expired'           => $expiredCount,
                'revenue'           => (float) $revenue,
            ],
            'departments' => $byDepartment,
        ]);
    }
}
