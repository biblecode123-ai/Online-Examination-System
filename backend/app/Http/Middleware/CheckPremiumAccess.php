<?php

namespace App\Http\Middleware;

use App\Services\EntitlementService;
use App\Services\PremiumEligibilityService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckPremiumAccess
{
    /**
     * Handle an incoming request.
     * Ensures only premium users can access certain routes/features.
     * Premium is determined by either:
     * 1. is_premium flag with valid premium_expires_at date
     * 2. Active subscription in subscriptions table
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'success' => false,
                'message' => 'Authentication required',
                'error' => 'Please login to access this resource'
            ], 401);
        }

        // Department Premium availability: a department below the question
        // threshold has no Premium offer at all — say so with the exact
        // message instead of a generic "upgrade" prompt (staff and Tutorial
        // students are unaffected).
        if (! EntitlementService::isStaff($user) && ! $user->isTutorial()) {
            $denial = PremiumEligibilityService::denial($user);
            if ($denial !== null) {
                return response()->json($denial, 403);
            }
        }

        // Check if user has premium status (includes both legacy and subscription-based)
        if (! $user->isPremium()) {
            return response()->json([
                'success' => false,
                'message' => 'Premium subscription required',
                'error' => 'This feature requires an active premium subscription',
                'data' => [
                    'is_premium' => false,
                    'upgrade_url' => '/api/subscriptions/plans'
                ]
            ], 403);
        }

        return $next($request);
    }
}
