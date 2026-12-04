<?php

namespace App\Http\Controllers; 

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Notifications\Auth\VerifyEmail as VerifyEmailNotification;
use App\Http\Resources\UserResource;
use App\Models\UserActivityLog;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;

class AuthController extends Controller
{
    /**
     * Register a new user
     *
     * SECURITY: Uses RegisterRequest for input validation and sanitization
     */
    public function register(RegisterRequest $request, TelegramService $telegramService): \Illuminate\Http\JsonResponse
    {
        // Validation is handled by RegisterRequest
        $validated = $request->validated();
        $studentRole = \App\Models\Role::where('slug', 'student')->first();
        
        try {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role_id' => $studentRole?->id,
                'is_active' => true,
                'telegram_username' => $request->telegram_username ?? null,
                'phone_number' => $request->phone_number ?? null,
            ]);

            // Load the role relationship so UserResource returns the correct slug
            $user->load('role');

            // Email verification: new accounts start unverified and receive the
            // signed verification link (queued). Never blocks registration —
            // a mail failure is logged, not thrown.
            try {
                $user->notify(new VerifyEmailNotification());
            } catch (\Throwable $e) {
                \Log::warning('Verification email dispatch failed: '.$e->getMessage(), ['user_id' => $user->id]);
            }

            // Create token for the user
            $token = $user->createToken('auth_token')->plainTextToken;

            // Log the registration (security monitoring)
            \Log::info('User registered successfully', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
            ]);

            // Notify admins via Telegram
            try {
                $roleName = is_string($user->role) ? $user->role : ($user->role->name ?? 'Student');
                $telegramService->notifyAdmins("🆕 <b>New User Registered!</b>\n\nName: {$user->name}\nEmail: {$user->email}\nRole: " . $roleName);
            } catch (\Exception $e) {
                \Log::warning('Telegram notification failed: ' . $e->getMessage());
            }

            // Log to Activity Log
            try {
                UserActivityLog::create([
                    'user_id' => $user->id,
                    'activity_type' => 'registration',
                    'description' => 'User registered a new account',
                ]);
            } catch (\Exception $e) {
                \Log::warning('Failed to create activity log: ' . $e->getMessage());
            }

            return response()->json([
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer',
            ], 201);

        } catch (\Illuminate\Database\QueryException $e) {
            \Log::error('Registration Database Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Database Error',
                'message' => 'A database error occurred while creating your account. ' . (config('app.debug') ? $e->getMessage() : 'Please try again.')
            ], 500);
        } catch (\Exception $e) {
            \Log::error('Registration Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Server Error',
                'message' => 'An unexpected error occurred. Please try again later.'
            ], 500);
        }
    }

    /**
     * Login user and create token
     *
     * SECURITY: Uses LoginRequest for input validation
     * Rate limiting is handled by Laravel's throttle middleware
     */
    public function login(LoginRequest $request): \Illuminate\Http\JsonResponse
    {
        // Validation is handled by LoginRequest

        if (! Auth::attempt($request->only('email', 'password'))) {
            // Log failed login attempt (security monitoring)
            \Log::warning('Failed login attempt', [
                'email' => $request->email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Invalid login credentials',
            ], 401);
        }

        $user = User::where('email', $request->email)->with('role')->first();

        // Check if user account is active
        if (! $user->is_active) {
            \Log::warning('Inactive user attempted login', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Your account is currently inactive. Please contact the administrator.',
            ], 403);
        }

        // Create token for the user with limited abilities and expiration
        $token = $user->createToken('auth_token', [
            'read:profile',
            'update:profile',
            'read:exams',
            'exams:attempt',
            'read:questions',
            'submit:answers',
        ])->plainTextToken;

        // Log successful login (security monitoring)
        \Log::info('User logged in successfully', [
            'user_id' => $user->id,
            'email' => $user->email,
            'ip' => $request->ip(),
        ]);

        // Log to Activity Log
        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'login',
            'description' => 'User logged into the system',
            'user_agent' => $request->userAgent(),
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
            'must_change_password' => (bool)$user->must_change_password,
        ]);
    }

    /**
     * Get authenticated user profile
     */
    public function profile(Request $request): \Illuminate\Http\JsonResponse
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json([
                    'success' => false,
                    'message' => 'User not authenticated',
                ], 401);
            }

            // Load relationships with error handling
            try {
                $user->load([
                    'studentExamPreferences',
                    'userActivityLogs',
                    'role',
                ]);
            } catch (\Exception $e) {
                \Log::warning('Failed to load user relationships: ' . $e->getMessage());
                // Continue without relationships if they fail
            }

            return response()->json([
                'user' => new UserResource($user),
            ]);
        } catch (\Exception $e) {
            \Log::error('Profile fetch failed: ' . $e->getMessage(), [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to load profile',
            ], 500);
        }
    }

    /**
     * Update user profile
     */
    public function updateProfile(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,'.$user->id,
            'phone_number' => 'nullable|string|max:20',
            'telegram_username' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // F-3: telegram_chat_id is never client-writable — the notification
        // target is owned exclusively by the verified bot link flow.
        $user->update($request->only(['name', 'email', 'telegram_username']));

        // Reload role to ensure UserResource returns the correct slug
        $user->load('role');

        return response()->json([
            'user' => new UserResource($user),
        ]);
    }

    /**
     * Change password
     */
    public function changePassword(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required',
            'password' => [
                'required',
                'string',
                'min:12', // Increased minimum length
                'confirmed', // Must match password_confirmation
                // Enforce password complexity
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]+$/',
            ],
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = $request->user();

        // Check current password
        if (! Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'message' => 'Current password is incorrect',
            ], 422);
        }

        // Update password
        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return response()->json([
            'message' => 'Password changed successfully',
        ]);
    }

    /**
     * Send password reset link to user's email
     */
    public function forgotPassword(Request $request): \Illuminate\Http\JsonResponse
    {
        // F-4: enumeration-safe — identical response whether or not the
        // email exists; throttling is handled silently by the broker.
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid input data.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $status = Password::sendResetLink(
            $request->only('email')
        );

        if ($status === Password::RESET_LINK_SENT || $status === Password::RESET_THROTTLED || $status === Password::INVALID_USER) {
            if ($status === Password::RESET_THROTTLED) {
                \Log::info('Password reset throttled', ['ip' => $request->ip()]);
            }
            if ($status === Password::INVALID_USER) {
                // F-4: unknown addresses answer with the identical generic
                // success — never reveal account existence via a 500.
                \Log::info('Password reset requested for unknown email', ['ip' => $request->ip()]);
            }

            return response()->json([
                'message' => 'If an account exists for that email, a reset link has been sent.',
            ], 200);
        }

        \Log::warning('Password reset broker error', ['status' => $status, 'ip' => $request->ip()]);

        return response()->json([
            'message' => 'Unable to process the request. Please try again later.',
        ], 500);
    }

    /**
     * Reset user's password
     */
    public function resetPassword(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // F-4: no `exists` rule (see V1 controller).
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
            'token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Invalid input data.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();

                // Revoke all tokens for security after password reset
                $user->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return response()->json([
                'message' => 'Your password has been reset successfully!',
            ], 200);
        }

        return response()->json([
            'message' => 'This password reset token is invalid or has expired.',
        ], 400);
    }

    /**
     * Logout user (revoke token)
     */
    public function logout(Request $request): \Illuminate\Http\JsonResponse
    {
        // Log to Activity Log before revoking token
        UserActivityLog::create([
            'user_id' => $request->user()->id,
            'activity_type' => 'logout',
            'description' => 'User logged out of the system',
        ]);

        // Revoke the token that was used to authenticate the current request
        /** @var \Laravel\Sanctum\PersonalAccessToken $token */
        $token = $request->user()->currentAccessToken();
        $token->delete();

        return response()->json([
            'message' => 'Successfully logged out',
        ]);
    }

    /**
     * Logout user from all devices (revoke all tokens)
     */
    public function logoutAll(Request $request): \Illuminate\Http\JsonResponse
    {
        // Revoke all tokens for the user
        $request->user()->tokens()->delete();

        return response()->json([
            'message' => 'Successfully logged out from all devices',
        ]);
    }
}
