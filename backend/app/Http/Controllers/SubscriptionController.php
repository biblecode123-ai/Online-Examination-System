<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Models\User;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Response;
use Carbon\Carbon;

class SubscriptionController extends Controller
{
    /**
     * Get current user's subscription.
     * GET /api/subscriptions/my
     */
    public function mySubscription(Request $request)
    {
        $user = $request->user();
        $subscription = $user->subscriptions()
            ->with('plan')
            ->where('status', 'active')
            ->where('end_date', '>', now())
            ->first();

        return response()->json([
            'success' => true,
            'data' => [
                'subscription' => $subscription,
                'is_premium' => $user->isPremium(),
                'premium_expires_at' => $user->premium_expires_at,
            ],
            'message' => null
        ]);
    }

    /**
     * Make a user premium (admin).
     * POST /api/admin/users/{id}/make-premium
     */
    public function makePremium(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'duration_days' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::findOrFail($id);
        $admin = $request->user();

        $durationDays = (int) $request->input('duration_days', 365);
        $startDate = now();
        $endDate = now()->addDays($durationDays);

        $plan = Plan::where('name', 'Premium')->first();

        // Create subscription
        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan?->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => 'active',
            'source' => 'admin',
            'created_by' => $admin->id,
        ]);

        // Update user premium status
        // If user already has premium, extend the expiration
        $currentExpiration = $user->premium_expires_at;
        $newExpiration = $endDate;

        if ($currentExpiration && $currentExpiration > now()) {
            // Extend existing premium
            $newExpiration = $currentExpiration->addDays($durationDays);
        }

        $user->update([
            'is_premium' => true,
            'premium_expires_at' => $newExpiration,
        ]);

        return response()->json([
            'success' => true,
            'data' => [
                'message' => 'User granted premium access',
                'subscription' => $subscription,
                'premium_expires_at' => $newExpiration,
            ],
            'message' => null
        ]);
    }

    /**
     * Remove premium from a user (admin).
     * POST /api/admin/users/{id}/remove-premium
     */
    public function removePremium($id)
    {
        $user = User::findOrFail($id);

        // Cancel all active subscriptions
        Subscription::where('user_id', $user->id)
            ->where('status', 'active')
            ->update(['status' => 'cancelled']);

        // Remove premium status
        $user->update([
            'is_premium' => false,
            'premium_expires_at' => null,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Premium access removed from user',
            'data' => null
        ]);
    }

    /**
     * Give premium to a user (giveaway).
     * POST /api/admin/users/{id}/giveaway
     */
    public function giveaway(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'duration_days' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::findOrFail($id);
        $admin = $request->user();

        $durationDays = (int) $request->input('duration_days', 365);
        $startDate = now();
        $endDate = now()->addDays($durationDays);

        $plan = Plan::where('name', 'Premium')->first();

        // Create subscription with giveaway source
        $subscription = Subscription::create([
            'user_id' => $user->id,
            'plan_id' => $plan?->id,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'status' => 'active',
            'source' => 'giveaway',
            'created_by' => $admin->id,
        ]);

        // Update user premium status
        // If user already has premium, extend the expiration
        $currentExpiration = $user->premium_expires_at;
        $newExpiration = $endDate;

        if ($currentExpiration && $currentExpiration > now()) {
            // Extend existing premium
            $newExpiration = $currentExpiration->addDays($durationDays);
        }

        $user->update([
            'is_premium' => true,
            'premium_expires_at' => $newExpiration,
        ]);

        return response()->json([
            'message' => 'Premium giveaway granted to user',
            'subscription' => $subscription,
            'premium_expires_at' => $newExpiration,
        ]);
    }

    /**
     * Get all subscriptions (admin).
     * GET /api/admin/subscriptions
     */
    public function index()
    {
        $subscriptions = Subscription::with(['user', 'plan', 'creator'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json(['subscriptions' => $subscriptions]);
    }

    /**
     * Get user's subscription history (admin).
     * GET /api/admin/users/{id}/subscriptions
     */
    public function userSubscriptions($id)
    {
        $user = User::findOrFail($id);
        $subscriptions = $user->subscriptions()->with('plan')->orderBy('created_at', 'desc')->paginate(20);

        return response()->json(['subscriptions' => $subscriptions]);
    }

    /**
     * Get revenue statistics (admin).
     * GET /api/admin/revenue
     * 
     * Returns revenue based on Premium plan pricing:
     * - Free: 0 ETB/year
     * - Premium: 200 ETB/year (as per business rule)
     */
    public function revenue()
    {
        try {
            $now = Carbon::now();
            $startOfMonth = $now->copy()->startOfMonth();
            $endOfMonth = $now->copy()->endOfMonth();

            // Total revenue from approved payments (Lifetime)
            $totalRevenue = \App\Models\SubscriptionPayment::where('status', 'approved')
                ->sum('amount') ?? 0;

            // Real Monthly revenue (This month only)
            $monthlyRevenue = \App\Models\SubscriptionPayment::where('status', 'approved')
                ->whereBetween('created_at', [$startOfMonth, $endOfMonth])
                ->sum('amount') ?? 0;

            // Count ALL active premium subscribers (Paid + Giveaway)
            $totalPremiumCount = User::where('is_premium', true)
                ->whereHas('role', function($q) {
                    $q->where('slug', 'student');
                })
                ->where(function($q) use ($now) {
                    $q->where('premium_expires_at', '>', $now)
                      ->orWhereNull('premium_expires_at');
                })->count();

            // Count only PAID premium subscribers
            $paidPremiumCount = User::whereHas('subscriptions', function ($q) use ($now) {
                $q->where('status', 'active')
                  ->where('end_date', '>', $now)
                  ->whereHas('plan', function ($pq) {
                      $pq->where('price', '>', 0);
                  });
            })->count();

            // Calculate by month for the last 6 months using REAL payment data
            $byMonth = [];
            for ($i = 5; $i >= 0; $i--) {
                $month = Carbon::now()->subMonths($i);
                $monthStart = $month->copy()->startOfMonth();
                $monthEnd = $month->copy()->endOfMonth();
                
                $monthRevenue = \App\Models\SubscriptionPayment::where('status', 'approved')
                    ->whereBetween('created_at', [$monthStart, $monthEnd])
                    ->sum('amount') ?? 0;

                $byMonth[] = [
                    'month' => $month->format('M'),
                    'year' => $month->year,
                    'revenue' => round($monthRevenue, 2),
                    'monthly' => round($monthRevenue, 2),
                    'total' => round($monthRevenue, 2)
                ];
            }

            return response()->json([
                'success' => true,
                'data' => [
                    'monthly' => round($monthlyRevenue, 2),
                    'lifetime' => round($totalRevenue, 2), 
                    'total' => round($totalRevenue, 2),
                    'currency' => 'ETB',
                    'total_premium_subscribers' => $totalPremiumCount,
                    'paid_premium_subscribers' => $paidPremiumCount,
                    'active_paid_subscribers' => $paidPremiumCount, // Explicitly named for dashboard
                    'premium_subscribers' => $totalPremiumCount, // Legacy support
                    'by_month' => $byMonth
                ],
                'message' => null
            ]);
        } catch (\Exception $e) {
            \Log::error('Revenue calculation error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to calculate revenue',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }

    /**
     * Get premium users (admin).
     * GET /api/admin/premium-users
     */
    public function premiumUsers(Request $request)
    {
        try {
            $limit = 10;

            $query = User::where('is_premium', true)
                ->where(function ($query) {
                    $query->where('premium_expires_at', '>', Carbon::now())
                        ->orWhereNull('premium_expires_at');
                });

            $premiumUsers = $query->with([
                'subscriptions.plan' => function ($query) {
                    $query->latest('start_date')->limit(1);
                }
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

            return response()->json([
                'success' => true,
                'data' => $premiumUsers,
                'message' => null
            ]);
        } catch (\Exception $e) {
            \Log::error('Premium users error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch premium users',
                'error' => config('app.debug') ? $e->getMessage() : null
            ], 500);
        }
    }
}
