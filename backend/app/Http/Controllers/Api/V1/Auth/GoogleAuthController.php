<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\User;
use App\Models\Role;
use App\Models\UserActivityLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends BaseController
{
    /**
     * Build a frontend URL from the configured SPA origin (FRONTEND_URL).
     *
     * Used for every Google web-flow redirect so production lands on the
     * real frontend instead of a hardcoded localhost address.
     */
    private function frontendUrl(string $path = ''): string
    {
        $base = rtrim((string) config('app.frontend_url'), '/');

        return $path === '' ? $base : $base.'/'.$path;
    }

    /**
     * Redirect to the frontend with a query parameter attached.
     *
     * Query values are URL-encoded by http_build_query — never interpolate
     * tokens or error strings into the URL manually.
     */
    private function frontendRedirect(string $path, array $query = [])
    {
        $url = $this->frontendUrl($path);

        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        return redirect($url);
    }
    /**
     * Redirect the user to Google for authentication.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function redirectToGoogle(): JsonResponse
    {
        $url = Socialite::driver('google')->stateless()->redirect()->getTargetUrl();

        return $this->successResponse([
            'url' => $url,
        ], 'Google redirect URL generated successfully.');
    }

    /**
     * Handle the callback from Google (web).
     *
     * Authenticates or registers a user based on the Google OAuth response.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function handleGoogleCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Exception $e) {
            return $this->frontendRedirect('login', ['error' => 'google_auth_failed']);
        }

        $user = User::where('google_id', $googleUser->id)->first();

        if ($user) {
            Auth::login($user);
            $token = $user->createToken('auth-token')->plainTextToken;

            UserActivityLog::create([
                'user_id' => $user->id,
                'activity_type' => 'login',
                'description' => 'Logged in with Google',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $this->frontendRedirect('auth/success', ['token' => $token]);
        }

        $existingUser = User::where('email', $googleUser->email)->first();

        if ($existingUser) {
            if ($existingUser->google_id !== null) {
                return $this->frontendRedirect('login', ['error' => 'email_already_linked']);
            }

            $existingUser->update([
                'google_id' => $googleUser->id,
                'avatar' => $googleUser->avatar,
                'email_verified' => true,
            ]);

            Auth::login($existingUser);
            $token = $existingUser->createToken('auth-token')->plainTextToken;

            UserActivityLog::create([
                'user_id' => $existingUser->id,
                'activity_type' => 'login',
                'description' => 'Linked and logged in with Google',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $this->frontendRedirect('auth/success', ['token' => $token]);
        }

        // Fetch student role id for foreign key
        $studentRole = Role::where('slug', 'student')->first();

        $user = User::create([
            'name' => $googleUser->name,
            'email' => $googleUser->email,
            'google_id' => $googleUser->id,
            'avatar' => $googleUser->avatar,
            'email_verified' => true,
            'password' => Hash::make(Str::random(24)),
            'role_id' => $studentRole ? $studentRole->id : null,
        ]);

        Auth::login($user);
        $token = $user->createToken('auth-token')->plainTextToken;

        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'registration',
            'description' => 'Registered with Google',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return $this->frontendRedirect('auth/success', ['token' => $token]);
    }

    /**
     * Authenticate or register a user via Google from a mobile app.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function handleGoogleMobile(Request $request): JsonResponse
    {
        // SECURITY: The client now sends a Google-issued ID token. Identity
        // claims (google_id, email, name, avatar) are read ONLY from the
        // verified token payload — never from client-supplied fields, which
        // previously allowed anyone to sign in as any known email address.
        $verification = \App\Services\Auth\GoogleTokenVerifier::verify($request->input('id_token'));

        if (! $verification['ok']) {
            \Log::warning('google_mobile_login.rejected', ['reason' => $verification['reason'], 'ip' => $request->ip()]);

            return $this->errorResponse('Google authentication failed: '.$verification['reason'].'.', 401);
        }

        $claims = $verification['claims'];

        // Account linking matches users by email, so only tokens whose email
        // Google itself has verified may drive that match.
        if (! $claims['email_verified']) {
            \Log::warning('google_mobile_login.rejected', ['reason' => 'email_not_verified', 'ip' => $request->ip()]);

            return $this->errorResponse('Your Google account email is not verified. Verify it with Google and try again.', 403);
        }

        $user = User::where('google_id', $claims['sub'])->first();

        if ($user) {
            Auth::login($user);
            $token = $user->createToken('auth-token')->plainTextToken;

            UserActivityLog::create([
                'user_id' => $user->id,
                'activity_type' => 'login',
                'description' => 'Logged in with Google (Mobile)',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $this->successResponse([
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role_id' => $user->role_id,
                    'is_premium' => method_exists($user, 'isPremium') ? $user->isPremium() : false,
                    'avatar' => $user->avatar,
                ],
                'token' => $token,
            ], 'Successfully logged in with Google');
        }

        $existingUser = User::where('email', $claims['email'])->first();

        if ($existingUser) {
            $existingUser->update([
                'google_id' => $claims['sub'],
                'avatar' => $claims['picture'] !== '' ? $claims['picture'] : $existingUser->avatar,
                'email_verified' => true,
            ]);

            Auth::login($existingUser);
            $token = $existingUser->createToken('auth-token')->plainTextToken;

            UserActivityLog::create([
                'user_id' => $existingUser->id,
                'activity_type' => 'login',
                'description' => 'Linked and logged in with Google (Mobile)',
                'ip_address' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $this->successResponse([
                'user' => [
                    'id' => $existingUser->id,
                    'name' => $existingUser->name,
                    'email' => $existingUser->email,
                    'role_id' => $existingUser->role_id,
                    'is_premium' => method_exists($existingUser, 'isPremium') ? $existingUser->isPremium() : false,
                    'avatar' => $existingUser->avatar,
                ],
                'token' => $token,
            ], 'Successfully linked Google account');
        }

        // Fetch student role id for foreign key
        $studentRole = Role::where('slug', 'student')->first();

        $user = User::create([
            'name' => $claims['name'] !== '' ? $claims['name'] : $claims['email'],
            'email' => $claims['email'],
            'google_id' => $claims['sub'],
            'avatar' => $claims['picture'] !== '' ? $claims['picture'] : null,
            'email_verified' => true,
            'password' => Hash::make(Str::random(24)),
            'role_id' => $studentRole ? $studentRole->id : null,
        ]);

        Auth::login($user);
        $token = $user->createToken('auth-token')->plainTextToken;

        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'registration',
            'description' => 'Registered with Google (Mobile)',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return $this->createdResponse([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role_id' => $user->role_id,
                'is_premium' => method_exists($user, 'isPremium') ? $user->isPremium() : false,
                'avatar' => $user->avatar,
            ],
            'token' => $token,
        ], 'Successfully registered with Google');
    }

    /**
     * Link Google account to an existing authenticated user.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function linkGoogleAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return $this->unauthorizedResponse('You must be logged in to link your Google account.');
        }

        if ($user->google_id !== null) {
            return $this->validationErrorResponse(['google_id' => ['Your account is already linked to a Google account.']], 'Already linked');
        }

        try {
            $url = Socialite::driver('google')->stateless()->redirect()->getTargetUrl();
            return $this->successResponse(['url' => $url], 'Google link URL generated successfully.');
        } catch (\Exception $e) {
            return $this->errorResponse('Unable to connect your Google account. Please try again.', 422);
        }
    }

    /**
     * Handle the callback for linking Google account.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function handleLinkCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Exception $e) {
            return $this->frontendRedirect('settings', ['error' => 'google_link_failed']);
        }

        $user = Auth::user();

        if (!$user) {
            return $this->frontendRedirect('login', ['error' => 'session_expired']);
        }

        $existingGoogleUser = User::where('google_id', $googleUser->id)->first();

        if ($existingGoogleUser && $existingGoogleUser->id !== $user->id) {
            return $this->frontendRedirect('settings', ['error' => 'google_already_taken']);
        }

        $existingEmailUser = User::where('email', $googleUser->email)
            ->where('id', '!=', $user->id)
            ->first();

        if ($existingEmailUser) {
            return $this->frontendRedirect('settings', ['error' => 'email_already_registered']);
        }

        $user->update([
            'google_id' => $googleUser->id,
            'avatar' => $googleUser->avatar ?? $user->avatar,
            'email_verified' => true,
        ]);

        return $this->frontendRedirect('settings', ['success' => 'google_linked']);
    }

    /**
     * Unlink Google account from an authenticated user.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function unlinkGoogleAccount(Request $request): JsonResponse
    {
        $user = $request->user();

        if (!$user) {
            return $this->unauthorizedResponse('You must be logged in to unlink your Google account.');
        }

        if ($user->google_id === null) {
            return $this->validationErrorResponse(['google_id' => ['Your account is not linked to Google.']], 'Not linked');
        }

        // password_set_at, not the password column: social sign-ups carry a
        // throwaway hash, so a non-null column is not a real recovery method.
        if (!$user->hasPassword()) {
            return $this->validationErrorResponse(
                ['password' => ['Please set a password before unlinking Google. This is required for security.']],
                'Cannot unlink'
            );
        }

        $user->update([
            'google_id' => null,
            'email_verified' => $user->email_verified,
        ]);

        return $this->successResponse(null, 'Google account unlinked successfully');
    }

    /**
     * Check if a Google account can be linked (pre-validation).
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function checkGoogleLink(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'google_email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $googleEmail = $request->google_email;
        $user = $request->user();

        $existingGoogleUser = User::where('google_id', '!=', null)
            ->where('email', $googleEmail)
            ->where('id', '!=', $user ? $user->id : 0)
            ->first();

        if ($existingGoogleUser) {
            return $this->successResponse([
                'can_link' => false,
            ], 'This Google account is already linked to another user.');
        }

        $existingEmailUser = User::where('email', $googleEmail)
            ->where('id', '!=', $user ? $user->id : 0)
            ->first();

        if ($existingEmailUser) {
            return $this->successResponse([
                'can_link' => false,
            ], 'This Google email is already registered with another account.');
        }

        return $this->successResponse([
            'can_link' => true,
        ], 'This Google account can be linked.');
    }
}