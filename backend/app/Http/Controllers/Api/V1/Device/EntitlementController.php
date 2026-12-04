<?php

namespace App\Http\Controllers\Api\V1\Device;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Authoritative entitlement source for the Android client.
 *
 * The client caches the response locally (offline mirror) and degrades to FREE
 * when this endpoint is unreachable — it never upgrades itself, so this is the
 * only place a plan may be granted.
 *
 * Free-launch mode: while the `payments_enabled` system setting is false, every
 * authenticated account receives the full Pro entitlement set. This mirrors
 * User::isPremium() so the Android app and the server web behaviour never
 * disagree about what a student may access.
 *
 * Response shape (consumed by EntitlementResponse.java):
 * {"success":true,"data":{"plan":"PRO","entitlements":[...],"expires_at":null}}
 */
class EntitlementController extends BaseController
{
    /**
     * Canonical Pro capability set. The keys must stay in sync with
     * `Entitlement.java` in the Android client, which parses them by name.
     */
    private const PRO_ENTITLEMENTS = [
        'FULL_HISTORICAL_EXAMS',
        'ADVANCED_EXPLANATIONS',
        'UNLIMITED_PRACTICE',
        'OFFLINE_DOWNLOADS',
        'ADVANCED_ANALYTICS',
        'WEAK_AREA_INTELLIGENCE',
        'PREMIUM_MOCK_EXAMS',
        'NO_ADS',
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! SystemSetting::paymentsEnabled()) {
            return response()->json([
                'success' => true,
                'data' => $this->payload('PRO', self::PRO_ENTITLEMENTS, null),
            ]);
        }

        if ($user->isPremium()) {
            $plan = $this->institutionAccount($user) ? 'INSTITUTION' : 'PRO';

            return response()->json([
                'success' => true,
                'data' => $this->payload($plan, self::PRO_ENTITLEMENTS, $user->premium_expires_at),
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $this->payload('FREE', [], null),
        ]);
    }

    /**
     * Institution accounts are driven by the plan name of an active
     * subscription, not by the premium flag.
     */
    private function institutionAccount(User $user): bool
    {
        $subscription = $user->activeSubscription();
        if (! $subscription || ! $subscription->plan) {
            return false;
        }

        $name = strtolower((string) $subscription->plan->name);

        return str_contains($name, 'institution') || str_contains($name, 'school');
    }

    private function payload(string $plan, array $entitlements, $expiresAt): array
    {
        return [
            'plan' => $plan,
            'entitlements' => $entitlements,
            'expires_at' => $expiresAt ? $expiresAt->toIso8601String() : null,
        ];
    }
}
