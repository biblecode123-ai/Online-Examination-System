<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\TelegramAccount;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\Auth\TelegramVerificationService;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Telegram authentication endpoints (v1 only).
 *
 *   POST   /api/v1/auth/telegram          login via verified widget payload
 *   POST   /api/v1/auth/telegram/link     link identity to the signed-in user
 *   DELETE /api/v1/auth/telegram          unlink
 *   GET    /api/v1/auth/telegram/status   current link state for the UI
 *
 * Identity claims are trusted only after TelegramVerificationService validates
 * the widget HMAC. The client never decides which Ofijan account a Telegram
 * identity belongs to.
 */
class TelegramAuthController extends BaseController
{
    public function __construct(
        private readonly TelegramVerificationService $verifier,
    ) {}

    /**
     * Login with a Telegram Login Widget payload.
     *
     * Flow (Phase 8/9): payload is verified; a linked user is logged in.
     * Unknown Telegram identities are NOT auto-registered — the response
     * carries `telegram_known: false` so the SPA can route the student into
     * "create account" or "link existing account" UX.
     */
    public function login(Request $request): JsonResponse
    {
        $verification = $this->verifyPayload($request);
        if ($verification === null) {
            return $this->errorResponse('Telegram authentication failed: invalid or expired payload.', 401);
        }

        $account = TelegramAccount::with('user')->where('telegram_user_id', $verification['id'])->first();

        if (! $account || ! $account->user) {
            Log::info('telegram_login.unknown_identity', [
                'telegram_user_id' => $verification['id'],
                'ip' => $request->ip(),
            ]);

            // Safe, actionable response; no account creation happened.
            return $this->successResponse(
                ['telegram_known' => false, 'identity' => $verification],
                'Telegram identity is not linked to an Ofijan account yet.'
            );
        }

        $user = $account->user;

        if (! $user->is_active) {
            Log::warning('telegram_login.inactive_user', ['user_id' => $user->id, 'ip' => $request->ip()]);

            return $this->forbiddenResponse('Your account is currently inactive. Please contact the administrator.');
        }

        // Admin/staff accounts must never authenticate through Telegram
        // (Phase 15): privileged sessions are password-only.
        $roleSlug = $user->role?->slug ?? $user->getRelationValue('role')?->slug;
        if ($roleSlug && $roleSlug !== 'student') {
            Log::warning('telegram_login.privileged_role_blocked', ['user_id' => $user->id, 'role' => $roleSlug, 'ip' => $request->ip()]);

            return $this->forbiddenResponse('Telegram login is available for student accounts only.');
        }

        $account->forceFill(['authed_at' => now()])->save();

        Auth::login($user);
        $token = $this->issueStudentToken($user);

        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'login',
            'description' => 'Logged in with Telegram',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Log::info('telegram_login_success', [
            'user_id' => $user->id,
            'telegram_user_id' => $verification['id'],
            'ip' => $request->ip(),
        ]);

        $user->load(['role', 'telegramAccount']);

        return $this->successResponse([
            'telegram_known' => true,
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Logged in with Telegram');
    }

    /**
     * Register a brand-new student account from a verified Telegram payload.
     *
     * Telegram provides no email and no password, so the account is created
     * with a placeholder email (the student adds a real one in their profile,
     * where normal email verification applies) and no password (Telegram is
     * the only credential until one is set). If the identity is already
     * linked to an account, registration is rejected — one Ofijan account
     * per Telegram identity, never a duplicate.
     */
    public function register(Request $request): JsonResponse
    {
        $verification = $this->verifyPayload($request);
        if ($verification === null) {
            return $this->errorResponse('Telegram registration failed: invalid or expired payload.', 401);
        }

        $existing = TelegramAccount::where('telegram_user_id', $verification['id'])->first();
        if ($existing) {
            Log::info('telegram_register.identity_exists', [
                'telegram_user_id' => $verification['id'],
                'existing_user_id' => $existing->user_id,
                'ip' => $request->ip(),
            ]);

            return $this->errorResponse(
                'This Telegram account already has an Ofijan account. Please log in instead.',
                409
            );
        }

        $displayName = trim(collect([
            $verification['first_name'],
            $verification['last_name'],
        ])->filter()->implode(' ')) ?: ($verification['username'] ?? 'Telegram Student');

        $user = null;

        try {
            $user = DB::transaction(function () use ($verification, $displayName) {
                $studentRole = \App\Models\Role::where('slug', 'student')->first();

                $created = User::create([
                    'name' => $displayName,
                    'email' => "tg-{$verification['id']}@telegram.ofijans.local",
                    // Telegram supplies no password; same convention as Google
                    // sign-ups — a random hash the student never uses. They set
                    // a real password from their profile when they want one.
                    'password' => Hash::make(Str::random(32)),
                    // password_set_at stays null: the user never chose this
                    // hash. The profile's "set your password" flow offers a
                    // recovery method; until then they must keep Telegram access.
                    'email_verified_at' => now(),
                    // Telegram authentication is itself proof of identity —
                    // auto-verify so the account isn't stuck in "unverified"
                    // limbo. The placeholder email can't receive a real link.
                    'role_id' => $studentRole?->id,
                    'is_active' => true,
                    'telegram_username' => $verification['username'],
                    'telegram_chat_id' => $verification['id'],
                ]);

                TelegramAccount::create([
                    'telegram_user_id' => $verification['id'],
                    'user_id' => $created->id,
                    'telegram_username' => $verification['username'],
                    'telegram_first_name' => $verification['first_name'],
                    'telegram_last_name' => $verification['last_name'],
                    'telegram_photo_url' => $verification['photo_url'],
                    'linked_at' => now(),
                    'authed_at' => now(),
                ]);

                return $created;
            });
        } catch (\Throwable $e) {
            Log::error('telegram_register.failed', [
                'telegram_user_id' => $verification['id'],
                'error' => $e->getMessage(),
                'ip' => $request->ip(),
            ]);

            return $this->errorResponse('Could not create your account. Please try again.', 500);
        }

        $token = $this->issueStudentToken($user);

        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'register',
            'description' => 'Registered with Telegram',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Log::info('telegram_register_success', [
            'user_id' => $user->id,
            'telegram_user_id' => $verification['id'],
            'ip' => $request->ip(),
        ]);

        $user->load(['role', 'telegramAccount']);

        return $this->successResponse([
            'telegram_known' => true,
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
        ], 'Welcome to Ofijan! Your account has been created.');
    }

    /**
     * Link the verified Telegram identity to the signed-in Ofijan user.
     *
     * Case A: identity unlinked -> link to the current user.
     * Case B: identity already linked to this user -> idempotent success.
     * Case C: identity linked to ANOTHER user -> reject, never transfer.
     */
    public function link(Request $request): JsonResponse
    {
        $user = $request->user();

        $verification = $this->verifyPayload($request);
        if ($verification === null) {
            return $this->errorResponse('Telegram linking failed: invalid or expired payload.', 401);
        }

        $existing = TelegramAccount::where('telegram_user_id', $verification['id'])->first();

        if ($existing && $existing->user_id !== $user->id) {
            Log::warning('telegram_link_failed.identity_owned_by_other', [
                'requesting_user_id' => $user->id,
                'owning_user_id' => $existing->user_id,
                'telegram_user_id' => $verification['id'],
                'ip' => $request->ip(),
            ]);

            return $this->errorResponse('This Telegram account is already linked to another Ofijan account.', 409);
        }

        // Soft email-verification gate on linking (audit §4.3): linking is an
        // account-security operation; students with legacy accounts can still
        // verify then link. The gate applies at link time only.
        if ($user->email_verified_at === null && $user->google_id === null) {
            return $this->errorResponse('Verify your email address before linking Telegram.', 403);
        }

        TelegramAccount::updateOrCreate(
            ['telegram_user_id' => $verification['id']],
            [
                'user_id' => $user->id,
                'telegram_username' => $verification['username'],
                'telegram_first_name' => $verification['first_name'],
                'telegram_last_name' => $verification['last_name'],
                'telegram_photo_url' => $verification['photo_url'],
                'linked_at' => $existing?->linked_at ?? now(),
            ]
        );

        // Keep the notification bot working for this user (delivery target),
        // without treating this as part of the authentication identity.
        $user->forceFill([
            'telegram_chat_id' => $verification['id'],
            'telegram_username' => $verification['username'] ?? $user->telegram_username,
        ])->save();

        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'telegram_link',
            'description' => 'Linked Telegram account',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Log::info('telegram_link_success', [
            'user_id' => $user->id,
            'telegram_user_id' => $verification['id'],
            'ip' => $request->ip(),
        ]);

        $user->load(['role', 'telegramAccount']);

        return $this->successResponse([
            'telegram_linked' => true,
            'telegram' => $this->identityPayload($user),
            'user' => new UserResource($user),
        ], 'Telegram account linked successfully');
    }

    /**
     * Unlink the signed-in user's Telegram identity.
     *
     * Phase 13 rule: only allowed when the user retains another login
     * method (password set, or a linked Google account).
     */
    public function unlink(Request $request): JsonResponse
    {
        $user = $request->user();

        $account = TelegramAccount::where('user_id', $user->id)->first();

        if (! $account) {
            return $this->notFoundResponse('Your account is not linked to Telegram.');
        }

        // password_set_at — not the password column — is the truth here: the
        // column is always non-null (throwaway hash for social accounts), but
        // only a user-chosen password is a real recovery method.
        $hasOtherMethod = $user->hasPassword()
            || ($user->google_id !== null && $user->google_id !== '');

        if (! $hasOtherMethod) {
            return $this->errorResponse(
                'Set a password (or link Google) before disconnecting Telegram, so you keep a way to sign in.',
                422
            );
        }

        $telegramUserId = $account->telegram_user_id;
        $account->delete();

        // Notification bot target cleared; identity metadata goes with it.
        $user->forceFill(['telegram_chat_id' => null])->save();

        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'telegram_unlink',
            'description' => 'Disconnected Telegram account',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        Log::info('telegram_unlink', [
            'user_id' => $user->id,
            'telegram_user_id' => $telegramUserId,
            'ip' => $request->ip(),
        ]);

        return $this->successResponse([
            'telegram_linked' => false,
        ], 'Telegram account disconnected');
    }

    /**
     * Link status for the signed-in user (drives the profile UI).
     */
    public function status(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load('telegramAccount');

        $account = $user->telegramAccount;

        return $this->successResponse([
            'telegram_linked' => $account !== null,
            'telegram' => $this->identityPayload($user),
        ], 'Telegram status');
    }

    // ------------------------------------------------------------------

    /**
     * Verify the widget payload in the request and return the canonical
     * identity array, or null after logging the rejection.
     *
     * Accepts the payload either flat (query params / form fields, the
     * widget's default) or nested under `telegram` (JSON clients).
     *
     * @return array{id: string, username: ?string, first_name: ?string, last_name: ?string, photo_url: ?string, auth_date: int}|null
     */
    private function verifyPayload(Request $request): ?array
    {
        $payload = $request->input('telegram', $request->all());
        if (! is_array($payload) || $payload === []) {
            return null;
        }

        $result = $this->verifier->verify($payload);

        if (! $result['ok']) {
            Log::warning('telegram_auth.rejected', [
                'reason' => $result['reason'],
                'endpoint' => $request->path(),
                'ip' => $request->ip(),
            ]);

            return null;
        }

        return $result['identity'];
    }

    /** Sanctum token with the same ability set as password login. */
    private function issueStudentToken(User $user): string
    {
        return $user->createToken('auth_token', [
            'read:profile',
            'update:profile',
            'read:exams',
            'exams:attempt',
            'read:questions',
            'submit:answers',
        ])->plainTextToken;
    }

    /** Identity payload for UI display (never includes auth hashes). */
    private function identityPayload(User $user): ?array
    {
        $account = $user->telegramAccount;

        if (! $account) {
            return null;
        }

        return [
            'telegram_user_id' => $account->telegram_user_id,
            'username' => $account->telegram_username,
            'first_name' => $account->telegram_first_name,
            'last_name' => $account->telegram_last_name,
            'photo_url' => $account->telegram_photo_url,
            'linked_at' => $account->linked_at?->toIso8601String(),
        ];
    }
}
