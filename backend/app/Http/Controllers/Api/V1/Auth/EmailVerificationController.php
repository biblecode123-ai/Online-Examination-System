<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\User;
use App\Notifications\Auth\VerifyEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Email verification for the SPA flow.
 *
 * GET  /api/v1/auth/email/verify/{id}/{hash}   signed + expiring link target
 * POST /api/v1/auth/email/verification-notification  authenticated resend
 *
 * The verification link itself is unauthenticated by nature (arrives by
 * email), so it is protected by Laravel's signed-URL signature + expiry,
 * the sha1(email) hash binding, and a per-link consumed guard (user can
 * click safely multiple times; DB write only on first success).
 */
class EmailVerificationController extends BaseController
{
    /**
     * Verify a signed email-verification link.
     *
     * Route: GET /api/v1/auth/email/verify/{user}/{hash}
     * Middleware: signed (validated before this method runs).
     */
    public function verify(Request $request, int $userId, string $hash): JsonResponse
    {
        $user = User::findOrFail($userId);
        // The hash binds this link to this email (tamper resistance): an
        // attacker can't re-point the signed link at another user id.
        if (! hash_equals(sha1($user->email), $hash)) {
            Log::warning('email_verification.failed_hash_mismatch', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            return $this->errorResponse('This verification link is not valid for this account.', 400);
        }

        if ($user->email_verified_at !== null) {
            // Idempotent: a reused-but-valid link reports success (Phase 22,
            // Scenario 5) instead of an error the UI can't act on.
            return $this->successResponse([
                'already_verified' => true,
                'email' => $user->email,
            ], 'Email is already verified.');
        }

        $user->forceFill(['email_verified_at' => now()])->save();

        // Keep the legacy boolean in sync during the deprecation window so
        // old code paths (Google flows read/write it) stay coherent.
        if ($user->exists && array_key_exists('email_verified', $user->getAttributes())) {
            $user->forceFill(['email_verified' => true])->save();
        }

        \App\Models\UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'email_verification',
            'description' => 'Email address verified',
        ]);

        Log::info('email_verification_success', [
            'user_id' => $user->id,
            'ip' => $request->ip(),
        ]);

        return $this->successResponse([
            'already_verified' => false,
            'email' => $user->email,
            'frontend_url' => rtrim((string) config('app.frontend_url'), '/'),
        ], 'Email verified successfully.');
    }

    /**
     * Resend the verification email (authenticated user only).
     *
     * Route: POST /api/v1/auth/email/verification-notification
     * Middleware: auth:sanctum + throttle:verification-resend
     */
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->email_verified_at !== null) {
            return $this->successResponse([
                'already_verified' => true,
            ], 'Email is already verified.');
        }

        // Plain null emails (shouldn't happen; users.email is non-null) —
        // fail safe rather than sending into the void.
        if (! $user->email) {
            return $this->errorResponse('Your account has no email address to verify.', 422);
        }

        $user->notify(new VerifyEmail());

        Log::info('email_verification_sent', [
            'user_id' => $user->id,
            'ip' => $request->ip(),
        ]);

        return $this->successResponse([
            'already_verified' => false,
        ], 'A new verification link has been sent to your email address.');
    }
}
