<?php

namespace App\Services\Auth;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\UserActivityLog;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;

class AuthService
{
    protected TelegramService $telegramService;

    public function __construct(TelegramService $telegramService)
    {
        $this->telegramService = $telegramService;
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $studentRole = Role::where('slug', 'student')->first();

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

            $token = $user->createToken('auth_token')->plainTextToken;

            \Log::info('User registered successfully', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
            ]);

            try {
                $roleName = is_string($user->role) ? $user->role : ($user->role->name ?? 'Student');
                $this->telegramService->notifyAdmins("🆕 <b>New User Registered!</b>\n\nName: {$user->name}\nEmail: {$user->email}\nRole: " . $roleName);
            } catch (\Exception $e) {
                \Log::warning('Telegram notification failed: ' . $e->getMessage());
            }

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
                'user' => $user,
                'token' => $token,
                'token_type' => 'Bearer',
            ], 201);
        } catch (\Illuminate\Database\QueryException $e) {
            \Log::error('Registration Database Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Database Error',
                'message' => 'A database error occurred while creating your account.',
            ], 500);
        } catch (\Exception $e) {
            \Log::error('Registration Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Server Error',
                'message' => 'An unexpected error occurred. Please try again later.',
            ], 500);
        }
    }

    public function login(LoginRequest $request): JsonResponse
    {
        if (!Auth::attempt($request->only('email', 'password'))) {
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

        $user = User::where('email', $request->email)->first();

        if (!$user->is_active) {
            \Log::warning('Inactive user attempted login', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Your account is currently inactive. Please contact the administrator.',
            ], 403);
        }

        $token = $user->createToken('auth_token', [
            'read:profile',
            'update:profile',
            'read:exams',
            'exams:attempt',
            'read:questions',
            'submit:answers',
        ])->plainTextToken;

        \Log::info('User logged in successfully', [
            'user_id' => $user->id,
            'email' => $user->email,
            'ip' => $request->ip(),
        ]);

        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'login',
            'description' => 'User logged into the system',
            'user_agent' => $request->userAgent(),
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'user' => $user,
            'token' => $token,
            'token_type' => 'Bearer',
            'must_change_password' => (bool) $user->must_change_password,
        ]);
    }

    public function profile(User $user): array
    {
        $user->load([
            'studentExamPreferences',
            'userActivityLogs',
        ]);

        return ['user' => $user];
    }

    public function updateProfile(User $user, array $data): User
    {
        $user->update($data);
        return $user;
    }

    public function changePassword(User $user, string $currentPassword, string $newPassword): bool
    {
        if (!Hash::check($currentPassword, $user->password)) {
            return false;
        }

        $user->update([
            'password' => Hash::make($newPassword),
        ]);

        return true;
    }

    public function forgotPassword(string $email): string
    {
        return Password::sendResetLink(['email' => $email]);
    }

    public function resetPassword(array $data): string
    {
        return Password::reset(
            $data,
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                ])->save();

                $user->tokens()->delete();
            }
        );
    }

    public function logout(User $user): void
    {
        UserActivityLog::create([
            'user_id' => $user->id,
            'activity_type' => 'logout',
            'description' => 'User logged out of the system',
        ]);

        $token = $user->currentAccessToken();
        $token->delete();
    }

    public function logoutAll(User $user): void
    {
        $user->tokens()->delete();
    }
}
