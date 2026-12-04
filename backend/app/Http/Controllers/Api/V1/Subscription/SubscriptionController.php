<?php

namespace App\Http\Controllers\Api\V1\Subscription;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SubscriptionController extends BaseController
{
    public function mySubscription(Request $request)
    {
        $user = $request->user();
        $subscription = $user->subscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where('end_date', '>', now())
            ->first();

        return $this->successResponse([
            'subscription' => $subscription,
            'is_premium' => $user->isPremium(),
            'premium_expires_at' => $user->premium_expires_at,
        ]);
    }

    public function makePremium(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'duration_days' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user = User::findOrFail($id);
        $admin = $request->user();

        $durationDays = (int) $request->input('duration_days', 365);

        // Extend from current expiry if still active, otherwise from now
        $baseDate = ($user->premium_expires_at && $user->premium_expires_at->isFuture())
            ? $user->premium_expires_at
            : now();

        $startDate = $baseDate;
        $endDate = $baseDate->copy()->addDays($durationDays);

        $plan = \App\Models\Plan::where('name', 'Premium')->first();

        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan?->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => 'active',
            'source' => 'admin',
            'created_by' => $admin->id,
        ]);

        $user->update([
            'is_premium' => true,
            'premium_expires_at' => $endDate,
        ]);

        return $this->successResponse([
            'message' => 'User granted premium access',
            'subscription' => $subscription,
            'premium_expires_at' => $endDate,
        ]);
    }

    public function removePremium($id)
    {
        $user = User::findOrFail($id);

        Subscription::where('user_id', $user->id)
            ->where('status', 'active')
            ->update(['status' => 'cancelled']);

        $user->update([
            'is_premium' => false,
            'premium_expires_at' => null,
        ]);

        return $this->successResponse(null, 'Premium access removed from user');
    }

    public function giveaway(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'duration_days' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user = User::findOrFail($id);
        $admin = $request->user();

        $durationDays = (int) $request->input('duration_days', 365);

        // Extend from current expiry if still active, otherwise from now
        $baseDate = ($user->premium_expires_at && $user->premium_expires_at->isFuture())
            ? $user->premium_expires_at
            : now();

        $startDate = $baseDate;
        $endDate = $baseDate->copy()->addDays($durationDays);

        $plan = \App\Models\Plan::where('name', 'Premium')->first();

        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan?->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => 'active',
            'source' => 'giveaway',
            'created_by' => $admin->id,
        ]);

        $user->update([
            'is_premium' => true,
            'premium_expires_at' => $endDate,
        ]);

        return $this->successResponse([
            'message' => 'Premium giveaway granted to user',
            'subscription' => $subscription,
            'premium_expires_at' => $endDate,
        ]);
    }

    public function index()
    {
        $subscriptions = Subscription::with(['user', 'plan', 'creator'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return $this->paginatedResponse($subscriptions);
    }

    public function userSubscriptions($id)
    {
        $user = User::findOrFail($id);
        $subscriptions = $user->subscriptions()->with('plan')->orderBy('created_at', 'desc')->paginate(20);

        return $this->paginatedResponse($subscriptions);
    }

    public function revenue()
    {
        try {
            $now = Carbon::now();
            $startOfMonth = $now->copy()->startOfMonth();
            $endOfMonth = $now->copy()->endOfMonth();

            $totalRevenue = SubscriptionPayment::where('status', 'approved')
                ->sum('amount') ?? 0;

            $monthlyRevenue = SubscriptionPayment::where('status', 'approved')
                ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                ->sum('amount') ?? 0;

            $totalPremiumCount = User::where('is_premium', true)
                ->whereHas('role', function ($q) {
                    $q->where('slug', 'student');
                })
                ->where('premium_expires_at', '>', $now)
                ->count();

            $paidPremiumCount = User::whereHas('subscriptions', function ($q) use ($now) {
                $q->where('status', 'active')
                  ->where('end_date', '>', $now)
                  ->whereHas('plan', function ($pq) {
                      $pq->where('price', '>', 0);
                  });
            })->count();

            $byMonth = [];
            for ($i = 5; $i >= 0; $i--) {
                $month = Carbon::now()->subMonths($i);
                $monthStart = $month->copy()->startOfMonth();
                $monthEnd = $month->copy()->endOfMonth();

                $monthRevenue = SubscriptionPayment::where('status', 'approved')
                    ->whereBetween('created_at', [$monthStart, $monthEnd])
                    ->sum('amount') ?? 0;

                $byMonth[] = [
                    'month' => $month->format('M'),
                    'year' => $month->year,
                    'revenue' => round($monthRevenue, 2),
                    'monthly' => round($monthRevenue, 2),
                    'total' => round($monthRevenue, 2),
                ];
            }

            return $this->successResponse([
                'monthly' => round($monthlyRevenue, 2),
                'lifetime' => round($totalRevenue, 2),
                'total' => round($totalRevenue, 2),
                'currency' => 'ETB',
                'total_premium_subscribers' => $totalPremiumCount,
                'paid_premium_subscribers' => $paidPremiumCount,
                'active_paid_subscribers' => $paidPremiumCount,
                'premium_subscribers' => $totalPremiumCount,
                'by_month' => $byMonth,
            ]);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to calculate revenue', $e);
        }
    }

    public function premiumUsers(Request $request)
    {
        try {
            $limit = 10;

            $query = User::where('is_premium', true)
                ->where('premium_expires_at', '>', Carbon::now());

            $premiumUsers = $query->with([
                'subscriptions.plan' => function ($query) {
                    $query->latest('start_date')->limit(1);
                },
            ])
            ->paginate($limit);

            $premiumUsers->getCollection()->transform(function ($user) {
                $latestSubscription = $user->subscriptions()->with('plan')->latest('start_date')->first();

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'is_premium' => $user->is_premium,
                    'premium_expires_at' => $user->premium_expires_at?->toISOString(),
                    'plan_name' => $latestSubscription?->plan?->name ?? 'Premium',
                    'plan_id' => $latestSubscription?->plan?->id,
                    'subscription_plan_id' => $latestSubscription?->plan?->id,
                    'amount_paid' => (float) ($latestSubscription?->plan?->price ?? 200),
                    'currency' => 'ETB',
                    'payment_status' => $latestSubscription?->status ?? 'active',
                    'last_payment_date' => $latestSubscription?->start_date?->toISOString(),
                ];
            });

            return $this->successResponse($premiumUsers);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch premium users', $e);
        }
    }

    public function extendPremium(Request $request, int $id)
    {
        $validator = Validator::make($request->all(), [
            'days' => 'required|integer|min:1|max:3650',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user = User::findOrFail($id);
        $admin = $request->user();

        $service = new \App\Services\Subscription\SubscriptionService();
        $result = $service->extendSubscription($user, (int) $request->input('days'), $admin);

        return $this->successResponse([
            'message' => 'Subscription extended successfully',
            'subscription' => $result['subscription'],
            'premium_expires_at' => $result['premium_expires_at'],
        ]);
    }

    public function cancelSubscription(int $id)
    {
        $user = User::findOrFail($id);

        $service = new \App\Services\Subscription\SubscriptionService();
        $service->cancelSubscription($user);

        return $this->successResponse(null, 'Subscription cancelled successfully');
    }
}
