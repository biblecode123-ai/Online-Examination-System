<?php

namespace App\Http\Controllers;

use App\Models\UserActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Socialite\Facades\Socialite;

class GoogleAuthController extends Controller
{
    /**
     * Authenticate or register a user via Google from a mobile app.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function handleGoogleMobile(Request $request)
    {
        // SECURITY: The client now sends a Google-issued ID token. Identity
        // claims (google_id, email, name, avatar) are read ONLY from the
        // verified token payload — never from client-supplied fields, which
        // previously allowed anyone to sign in as any known email address.
        $verification = \App\Services\Auth\GoogleTokenVerifier::verify($request->input('id_token'));

        if (! $verification['ok']) {
            \Log::warning('google_mobile_login.rejected', ['reason' => $verification['reason'], 'ip' => $request->ip()]);

            return response()->json([
                'error' => 'Authentication failed',
                'message' => 'Google authentication failed. Please try again.',
            ], 401);
        }

        $claims = $verification['claims'];

        // Account linking matches users by email, so only tokens whose email
        // Google itself has verified may drive that match.
        if (! $claims['email_verified']) {
            \Log::warning('google_mobile_login.rejected', ['reason' => 'email_not_verified', 'ip' => $request->ip()]);

            return response()->json([
                'error' => 'Email not verified',
                'message' => 'Your Google account email is not verified. Verify it with Google and try again.',
            ], 403);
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

            return response()->json([
                'message' => 'Successfully logged in with Google',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->getRelationValue('role')?->slug ?? 'student',
                    'is_premium' => $user->isPremium(),
                    'avatar' => $user->avatar,
                ],
                'token' => $token,
            ]);
        }

        $existingUser = User::where('email', $claims['email'])->first();

        if ($existingUser) {
            // Never overwrite an existing Google link with a different one —
            // that would silently move the account to a different identity.
            if ($existingUser->google_id !== null) {
                return response()->json([
                    'error' => 'Account conflict',
                    'message' => 'This email is already associated with another Google account.',
                    'code' => 'GOOGLE_EMAIL_CONFLICT',
                ], 409);
            }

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

            return response()->json([
                'message' => 'Successfully linked Google account',
                'user' => [
                    'id' => $existingUser->id,
                    'name' => $existingUser->name,
                    'email' => $existingUser->email,
                    'role' => $existingUser->getRelationValue('role')?->slug ?? 'student',
                    'is_premium' => $existingUser->isPremium(),
                    'avatar' => $existingUser->avatar,
                ],
                'token' => $token,
            ]);
        }

        $user = User::create([
            'name' => $claims['name'] !== '' ? $claims['name'] : $claims['email'],
            'email' => $claims['email'],
            'google_id' => $claims['sub'],
            'avatar' => $claims['picture'] !== '' ? $claims['picture'] : null,
            'email_verified' => true,
            'password' => Hash::make(\Illuminate\Support\Str::random(24)),
            'role' => 'student',
        ]);

        // Assign student role via new roles relationship
        if (class_exists(\App\Models\Role::class)) {
            $studentRole = \App\Models\Role::where('slug', 'student')->first();
            if ($studentRole) {
                $user->roles()->sync([$studentRole->id]);
            }
        }

        Auth::login($user);
        $token = $user->createToken('auth-token')->plainTextToken;

        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'registration',
            'description' => 'Registered with Google (Mobile)',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'message' => 'Successfully registered with Google',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRelationValue('role')?->slug ?? 'student',
                'is_premium' => $user->isPremium(),
                'avatar' => $user->avatar,
            ],
            'token' => $token,
        ], 201);
    }
    /**
     * Redirect the user to Google for authentication.
     *
     * @return \Illuminate\Http\Response
     */
    public function redirectToGoogle()
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    /**
     * Handle the callback from Google.
     *
     * @return \Illuminate\Http\Response
     */
    public function handleGoogleCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to authenticate with Google',
                'message' => 'Unable to complete Google authentication. Please try again.',
            ], 422);
        }

        // Check if user already exists with this Google ID
        $user = User::where('google_id', $googleUser->id)->first();

        if ($user) {
            // User exists, log them in
            Auth::login($user);
            $token = $user->createToken('auth-token')->plainTextToken;

            // Log activity
            UserActivityLog::create([
                'user_id' => $user->id,
                'activity_type' => 'login',
                'description' => 'Logged in with Google',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return response()->json([
                'message' => 'Successfully logged in with Google',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->getRelationValue('role')?->slug ?? 'student',
                    'is_premium' => $user->isPremium(),
                    'avatar' => $user->avatar,
                ],
                'token' => $token,
            ]);
        }

        // Check if user exists with the same email
        $existingUser = User::where('email', $googleUser->email)->first();

        if ($existingUser) {
            // User exists but hasn't linked Google account
            // Check if they want to link or if there's a conflict
            if ($existingUser->google_id !== null) {
                // Another Google account is linked to this email
                return response()->json([
                    'error' => 'Account conflict',
                    'message' => 'This email is already associated with another Google account.',
                    'code' => 'GOOGLE_EMAIL_CONFLICT',
                ], 409);
            }

            // Link Google account to existing user
            $existingUser->update([
                'google_id' => $googleUser->id,
                'avatar' => $googleUser->avatar,
                'email_verified' => true,
            ]);

            Auth::login($existingUser);
            $token = $existingUser->createToken('auth-token')->plainTextToken;

            // Log activity
            UserActivityLog::create([
                'user_id' => $existingUser->id,
                'activity_type' => 'login',
                'description' => 'Linked and logged in with Google',
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return response()->json([
                'message' => 'Successfully linked Google account',
                'user' => [
                    'id' => $existingUser->id,
                    'name' => $existingUser->name,
                    'email' => $existingUser->email,
                    'role' => $existingUser->getRelationValue('role')?->slug ?? 'student',
                    'is_premium' => $existingUser->isPremium(),
                    'avatar' => $existingUser->avatar,
                ],
                'token' => $token,
            ]);
        }

        // Create new user
        $user = User::create([
            'name' => $googleUser->name,
            'email' => $googleUser->email,
            'google_id' => $googleUser->id,
            'avatar' => $googleUser->avatar,
            'email_verified' => true,
            'password' => Hash::make(\Illuminate\Support\Str::random(24)),
            'role' => 'student',
        ]);

        // Assign student role via new roles relationship
        if (class_exists(\App\Models\Role::class)) {
            $studentRole = \App\Models\Role::where('slug', 'student')->first();
            if ($studentRole) {
                $user->roles()->sync([$studentRole->id]);
            }
        }

        Auth::login($user);
        $token = $user->createToken('auth-token')->plainTextToken;

        // Log activity
        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'registration',
            'description' => 'Registered with Google',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return response()->json([
            'message' => 'Successfully registered with Google',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRelationValue('role')?->slug ?? 'student',
                'is_premium' => $user->isPremium(),
                'avatar' => $user->avatar,
            ],
            'token' => $token,
        ], 201);
    }

    /**
     * Link Google account to an existing authenticated user.
     *
     * @return \Illuminate\Http\Response
     */
    public function linkGoogleAccount(Request $request)
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'error' => 'Unauthorized',
                'message' => 'You must be logged in to link your Google account.',
            ], 401);
        }

        // Check if user already has a Google account linked
        if ($user->google_id !== null) {
            return response()->json([
                'error' => 'Already linked',
                'message' => 'Your account is already linked to a Google account.',
            ], 422);
        }

        try {
            // Get the Google user from the OAuth redirect
            // This will redirect to Google and come back
            return Socialite::driver('google')->stateless()->redirect();
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to connect Google',
                'message' => 'Unable to connect your Google account. Please try again.',
            ], 422);
        }
    }

    /**
     * Handle the callback for linking Google account.
     *
     * @return \Illuminate\Http\Response
     */
    public function handleLinkCallback()
    {
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Failed to authenticate with Google',
                'message' => 'Unable to complete Google authentication. Please try again.',
            ], 422);
        }

        $user = Auth::user();

        if (! $user) {
            return response()->json([
                'error' => 'Unauthorized',
                'message' => 'Session expired. Please log in again.',
            ], 401);
        }

        // Check if this Google ID is already linked to another user
        $existingGoogleUser = User::where('google_id', $googleUser->id)->first();

        if ($existingGoogleUser && $existingGoogleUser->id !== $user->id) {
            return response()->json([
                'error' => 'Account conflict',
                'message' => 'This Google account is already linked to another user.',
                'code' => 'GOOGLE_ALREADY_LINKED',
            ], 409);
        }

        // Check if another user has the same email
        $existingEmailUser = User::where('email', $googleUser->email)
            ->where('id', '!=', $user->id)
            ->first();

        if ($existingEmailUser) {
            return response()->json([
                'error' => 'Email conflict',
                'message' => 'This Google email is already registered with another account.',
                'code' => 'GOOGLE_EMAIL_CONFLICT',
            ], 409);
        }

        // Link the Google account
        $user->update([
            'google_id' => $googleUser->id,
            'avatar' => $googleUser->avatar ?? $user->avatar,
            'email_verified' => true,
        ]);

        return response()->json([
            'message' => 'Google account linked successfully',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->getRelationValue('role')?->slug ?? 'student',
                'is_premium' => $user->isPremium(),
                'avatar' => $user->avatar,
            ],
        ]);
    }

    /**
     * Unlink Google account from an authenticated user.
     *
     * @return \Illuminate\Http\Response
     */
    public function unlinkGoogleAccount(Request $request)
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'error' => 'Unauthorized',
                'message' => 'You must be logged in to unlink your Google account.',
            ], 401);
        }

        if ($user->google_id === null) {
            return response()->json([
                'error' => 'Not linked',
                'message' => 'Your account is not linked to Google.',
            ], 422);
        }

        // Check if user has a password set
        if (! $user->password) {
            return response()->json([
                'error' => 'Cannot unlink',
                'message' => 'Please set a password before unlinking Google. This is required for security.',
                'code' => 'PASSWORD_REQUIRED',
            ], 422);
        }

        $user->update([
            'google_id' => null,
            'email_verified' => $user->email_verified, // Keep email verified status
        ]);

        return response()->json([
            'message' => 'Google account unlinked successfully',
        ]);
    }

    /**
     * Check if a Google account can be linked (for pre-validation).
     *
     * @return \Illuminate\Http\Response
     */
    public function checkGoogleLink(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'google_email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $googleEmail = $request->google_email;
        $user = $request->user();

        // Check if this Google email is already linked to another user
        $existingGoogleUser = User::where('google_id', '!=', null)
            ->where('email', $googleEmail)
            ->where('id', '!=', $user ? $user->id : 0)
            ->first();

        if ($existingGoogleUser) {
            return response()->json([
                'can_link' => false,
                'message' => 'This Google account is already linked to another user.',
            ]);
        }

        // Check if another user has the same email
        $existingEmailUser = User::where('email', $googleEmail)
            ->where('id', '!=', $user ? $user->id : 0)
            ->first();

        if ($existingEmailUser) {
            return response()->json([
                'can_link' => false,
                'message' => 'This Google email is already registered with another account.',
            ]);
        }

        return response()->json([
            'can_link' => true,
            'message' => 'This Google account can be linked.',
        ]);
    }
}
