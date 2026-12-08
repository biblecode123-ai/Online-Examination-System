<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Notifications\Auth\VerifyEmail as VerifyEmailNotification;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Models\Role;
use App\Models\UserActivityLog;
use App\Services\TelegramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;

class AuthController extends BaseController
{
    /**
     * Register a new user.
     *
     * SECURITY: Uses RegisterRequest for input validation and sanitization.
     * Creates a Sanctum token for immediate authentication.
     *
     * @param  RegisterRequest  $request
     * @param  TelegramService  $telegramService
     * @return \Illuminate\Http\JsonResponse
     */
    public function register(RegisterRequest $request, TelegramService $telegramService): JsonResponse
    {
        $validated = $request->validated();
        $studentRole = Role::where('slug', 'student')->first();

        try {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'password_set_at' => now(),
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

            $token = $user->createToken('auth_token')->plainTextToken;

            \Log::info('User registered successfully', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
            ]);

            try {
                $roleName = is_string($user->role) ? $user->role : ($user->role->name ?? 'Student');
                $telegramService->notifyAdmins("🆕 <b>New User Registered!</b>\n\nName: {$user->name}\nEmail: {$user->email}\nRole: " . $roleName);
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

            return $this->createdResponse([
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer',
            ], 'User registered successfully');

        } catch (\Illuminate\Database\QueryException $e) {
            \Log::error('Registration Database Error: ' . $e->getMessage());
            return $this->serverErrorResponse(
                'A database error occurred while creating your account. ' . (config('app.debug') ? $e->getMessage() : 'Please try again.')
            );
        } catch (\Exception $e) {
            \Log::error('Registration Error: ' . $e->getMessage());
            return $this->serverErrorResponse('An unexpected error occurred. Please try again later.');
        }
    }

    /**
     * Login user and create a Sanctum token.
     *
     * SECURITY: Uses LoginRequest for input validation.
     * Rate limiting is handled by Laravel's throttle middleware.
     *
     * @param  LoginRequest  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function login(LoginRequest $request): JsonResponse
    {
        if (! Auth::attempt($request->only('email', 'password'))) {
            \Log::warning('Failed login attempt', [
                'email' => $request->email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $this->errorResponse('Invalid login credentials', 401);
        }

        $user = User::where('email', $request->email)->with(['role', 'department'])->first();

        if (! $user->is_active) {
            \Log::warning('Inactive user attempted login', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            return $this->forbiddenResponse('Your account is currently inactive. Please contact the administrator.');
        }

        // This endpoint backs the online examination portal, a student-facing
        // surface: privileged roles (admin, teacher, encoder) must authenticate
        // through their own entry points. Mirrors the student-only rule already
        // enforced in TelegramAuthController::login.
        $roleSlug = $user->role?->slug;
        if ($roleSlug && $roleSlug !== 'student') {
            \Log::warning('Non-student account blocked from student login', [
                'user_id' => $user->id,
                'role' => $roleSlug,
                'ip' => $request->ip(),
            ]);

            return $this->forbiddenResponse('The online examination portal is available to student accounts only.');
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

        return $this->successResponse([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
            'must_change_password' => (bool) $user->must_change_password,
        ], 'Login successful');
    }

    /**
     * Staff sign-in for administrator and teacher accounts.
     *
     * The student portal endpoint (/v1/login) deliberately rejects staff, so
     * the teacher/admin portal authenticates here instead. Validation, token
     * issuance and activity logging mirror the student login; the role gate
     * is the only difference.
     */
    public function staffLogin(LoginRequest $request): JsonResponse
    {
        if (! Auth::attempt($request->only('email', 'password'))) {
            \Log::warning('Failed staff login attempt', [
                'email' => $request->email,
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return $this->errorResponse('Invalid login credentials', 401);
        }

        $user = User::where('email', $request->email)->with(['role', 'department'])->first();

        if (! $user->is_active) {
            \Log::warning('Inactive staff login attempt', [
                'user_id' => $user->id,
                'ip' => $request->ip(),
            ]);

            return $this->forbiddenResponse('Your account is currently inactive. Please contact the administrator.');
        }

        $roleSlug = $user->role?->slug;
        if (! in_array($roleSlug, ['admin', 'teacher'], true)) {
            \Log::warning('Non-staff account blocked from staff login', [
                'user_id' => $user->id,
                'role' => $roleSlug,
                'ip' => $request->ip(),
            ]);

            return $this->forbiddenResponse('Staff sign-in is available to administrator and teacher accounts only.');
        }

        $token = $user->createToken('staff_auth_token', ['*'])->plainTextToken;

        \Log::info('Staff logged in successfully', [
            'user_id' => $user->id,
            'email' => $user->email,
            'role' => $roleSlug,
            'ip' => $request->ip(),
        ]);

        try {
            UserActivityLog::create([
                'user_id' => $user->id,
                'activity_type' => 'login',
                'description' => 'Staff member logged into the system',
                'user_agent' => $request->userAgent(),
                'ip_address' => $request->ip(),
            ]);
        } catch (\Exception $e) {
            \Log::warning('Failed to create staff login activity log: ' . $e->getMessage());
        }

        return $this->successResponse([
            'user' => new UserResource($user),
            'token' => $token,
            'token_type' => 'Bearer',
            'must_change_password' => (bool) $user->must_change_password,
        ], 'Login successful');
    }

    /**
     * Get authenticated user profile.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function profile(Request $request): JsonResponse
    {
        try {
            $user = $request->user();

            if (! $user) {
                return $this->unauthorizedResponse('User not authenticated');
            }

            try {
                $user->load([
                    'studentExamPreferences',
                    'userActivityLogs',
                    'university',
                    'department',
                    'role',
                ]);
            } catch (\Exception $e) {
                \Log::warning('Failed to load user relationships: ' . $e->getMessage());
            }

            return $this->successResponse([
                'user' => new UserResource($user),
            ]);
        } catch (\Exception $e) {
            \Log::error('Profile fetch failed: ' . $e->getMessage(), [
                'user_id' => $request->user()?->id,
                'exception' => $e,
            ]);

            return $this->serverErrorResponse('Failed to load profile');
        }
    }

    /**
     * Update user profile.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function updateProfile(Request $request): JsonResponse
    {
        $user = $request->user();

        $validator = Validator::make($request->all(), [
            'name' => 'sometimes|required|string|max:255',
            'email' => 'sometimes|required|string|email|max:255|unique:users,email,' . $user->id,
            'telegram_username' => 'nullable|string|max:255',
            'phone_number' => 'nullable|string|max:20',
            'gender' => 'nullable|string|in:male,female,other',
            // Ids are resolved (not hard-validated) below: a stale id from an
            // older list must not fail the whole save — see resolve*Id().
            'department_id' => 'nullable|integer',
            'university_id' => 'nullable|integer',
            'department_name' => 'nullable|string|max:255',
            'university_name' => 'nullable|string|max:255',
            // Exam-category selections from the profile form: a list of
            // category NAMES (strings) or ids. Previously this key was sent
            // but never validated nor persisted — the save reported success
            // while the categories were silently dropped, which then locked
            // the department select ("Select an exam category first") on
            // every reload.
            'preferences' => 'sometimes|array',
            'exam_category_id' => 'nullable|integer',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user->update(array_merge(
            $request->only([
                'name', 'email', 'telegram_username',
                'phone_number', 'gender',
            ]),
            [
                'department_id' => $this->resolveDepartmentId($request),
                'university_id' => $this->resolveUniversityId($request),
            ]
        ));

        $this->syncExamPreferences($request, $user);

        $user->load('university', 'department', 'role', 'studentExamPreferences.category');

        return $this->successResponse([
            'user' => new UserResource($user),
        ], 'Profile updated successfully');
    }

    /**
     * Resolve the department id to persist.
     *
     * The profile form sends BOTH the id and the name. An id that no longer
     * exists (deleted/renamed row, or a bundled fallback list whose ids never
     * matched the database) used to 422 the entire save — including fields
     * unrelated to the department, so a student updating their Telegram
     * username got a bare "Validation failed". Fall back to a name match, and
     * clear the id when neither resolves.
     */
    private function resolveDepartmentId(Request $request)
    {
        $id = $request->input('department_id');

        if ($id !== null && \App\Models\Department::whereKey($id)->exists()) {
            return (int) $id;
        }

        $name = trim((string) ($request->input('department_name') ?? $request->input('department') ?? ''));
        if ($name !== '') {
            $byName = \App\Models\Department::where('name', $name)->value('id');
            if ($byName) {
                return (int) $byName;
            }
        }

        return null;
    }

    /** Same contract as resolveDepartmentId() for the university column. */
    private function resolveUniversityId(Request $request)
    {
        $id = $request->input('university_id');

        if ($id !== null && \App\Models\University::whereKey($id)->exists()) {
            return (int) $id;
        }

        $name = trim((string) ($request->input('university_name') ?? $request->input('university') ?? ''));
        if ($name !== '') {
            $byName = \App\Models\University::where('name', $name)->value('id');
            if ($byName) {
                return (int) $byName;
            }
        }

        return null;
    }

    /**
     * Persist the profile form's exam-category selections.
     *
     * The form sends `preferences` (selected category names, in order) plus
     * `exam_category_id` (the first selection). The table holds one row per
     * category (student_id, category_id), so the whole set is REPLACED on
     * every save: deselected categories are removed, new ones inserted —
     * clearing the list persists as an empty selection too.
     *
     * Only runs when the key is present, so other clients of PUT /profile
     * that don't manage categories are unaffected.
     */
    private function syncExamPreferences(Request $request, \App\Models\User $user): void
    {
        if (! $request->has('preferences')) {
            return;
        }

        $entries = $request->input('preferences');
        $entries = is_array($entries) ? $entries : [];

        $categoryIds = [];
        foreach ($entries as $entry) {
            $id = is_numeric($entry)
                ? (int) $entry
                : (int) (\App\Models\ExamCategory::where('name', trim((string) $entry))->value('id'));

            if ($id > 0) {
                $categoryIds[$id] = $id; // keyed → de-duplicated, order kept
            }
        }

        // Legacy single-selection field: keep it as the first category when
        // the caller sent it but no preferences list (or an empty one).
        $first = $request->input('exam_category_id');
        if ($first !== null && is_numeric($first) && $categoryIds === []) {
            $id = (int) $first;
            if (\App\Models\ExamCategory::whereKey($id)->exists()) {
                $categoryIds[$id] = $id;
            }
        }

        $keep = array_values($categoryIds);
        $existing = \App\Models\StudentExamPreference::where('student_id', $user->id)->get();

        foreach ($existing as $row) {
            if (! in_array((int) $row->category_id, $keep, true)) {
                $row->delete();
            }
        }

        $held = $existing->pluck('category_id')->map(fn ($id) => (int) $id)->all();
        foreach ($keep as $categoryId) {
            if (! in_array($categoryId, $held, true)) {
                \App\Models\StudentExamPreference::create([
                    'student_id' => $user->id,
                    'category_id' => $categoryId,
                ]);
            }
        }
    }

    /**
     * Register a new promoter account.
     *
     * Auto-assigns the 'promoter' role (no approval needed).
     * Creates a Sanctum token for immediate authentication.
     *
     * @param  RegisterRequest  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function registerPromoter(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $promoterRole = Role::where('slug', 'promoter')->first();

        if (!$promoterRole) {
            return $this->serverErrorResponse('Promoter role is not configured. Please contact the administrator.');
        }

        try {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'role_id' => $promoterRole->id,
                'is_active' => true,
                'must_change_password' => true,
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

            $token = $user->createToken('auth_token')->plainTextToken;

            \Log::info('Promoter registered successfully', [
                'user_id' => $user->id,
                'email' => $user->email,
                'ip' => $request->ip(),
            ]);

            try {
                \App\Models\UserActivityLog::create([
                    'user_id' => $user->id,
                    'activity_type' => 'promoter_registration',
                    'description' => 'User registered as an affiliate promoter',
                ]);
            } catch (\Exception $e) {
                \Log::warning('Failed to create activity log: ' . $e->getMessage());
            }

            return $this->createdResponse([
                'user' => new UserResource($user),
                'token' => $token,
                'token_type' => 'Bearer',
                'role' => 'promoter',
            ], 'Promoter account created successfully. Please change your password on first login.');

        } catch (\Illuminate\Database\QueryException $e) {
            \Log::error('Promoter Registration Database Error: ' . $e->getMessage());
            return $this->serverErrorResponse(
                'A database error occurred while creating your account. ' . (config('app.debug') ? $e->getMessage() : 'Please try again.')
            );
        } catch (\Exception $e) {
            \Log::error('Promoter Registration Error: ' . $e->getMessage());
            return $this->serverErrorResponse('An unexpected error occurred. Please try again later.');
        }
    }

    /**
     * Change user password.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function changePassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'current_password' => 'required',
            'password' => [
                'required',
                'string',
                'min:12',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]+$/',
            ],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user = $request->user();

        if (! Hash::check($request->current_password, $user->password)) {
            return $this->validationErrorResponse(['current_password' => ['Current password is incorrect']], 'Validation failed');
        }

        $user->update([
            'password' => Hash::make($request->password),
            'password_set_at' => now(),
            'must_change_password' => false,
        ]);

        return $this->successResponse(null, 'Password changed successfully');
    }

    /**
     * First-time password setup for social sign-ups (Telegram/Google).
     *
     * These accounts carry a random throwaway hash the user never knows, so
     * the normal change-password flow (current password required) cannot
     * serve them. This endpoint works only while the user has never set a
     * password (password_set_at null); afterwards they must use
     * change-password. Requires a Sanctum session — the social login itself
     * is the proof of identity.
     */
    public function setPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'password' => [
                'required',
                'string',
                'min:12',
                'confirmed',
                'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]+$/',
            ],
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user = $request->user();

        if ($user->hasPassword()) {
            return $this->errorResponse(
                'You already have a password. Use change password instead.',
                409
            );
        }

        $user->update([
            'password' => Hash::make($request->password),
            'password_set_at' => now(),
            // Social sign-ups carry a placeholder email that can't receive
            // verification links. Setting a password proves the user is
            // real — auto-verify so the account isn't stuck in limbo.
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        // Activity trail entry, same convention as other auth events.
        try {
            UserActivityLog::create([
                'user_id' => $user->id,
                'activity_type' => 'password_set',
                'description' => 'Password set for the first time (social sign-up recovery method added)',
            ]);
        } catch (\Exception $e) {
            \Log::warning('Failed to log password_set activity: ' . $e->getMessage());
        }

        return $this->successResponse(null, 'Password set successfully. You can now sign in with your password.');
    }

    /**
     * Send password reset link to user's email.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        // F-4: no `exists` rule and no user-specific failures. Every caller
        // receives the same response whether or not the address exists, so
        // the endpoint cannot be used to enumerate registered emails.
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray(), 'Invalid input data.');
        }

        $email = $request->input('email');

        // Telegram/Google placeholder emails (tg-{id}@telegram.ofijans.local
        // or {id}@google.oijans.local) cannot receive a real reset link.
        // Detect them early and tell the user to set a password from their
        // profile instead — the same generic response avoids enumeration.
        if (preg_match('/^(tg-\d+@telegram\.ofijans\.local|[\w.-]+@google\.oijans\.local)$/i', $email)) {
            \Log::info('Password reset requested for social placeholder email', [
                'email' => $email,
                'ip' => $request->ip(),
            ]);

            return $this->successResponse(
                [
                    'social_account' => true,
                    'hint' => 'Log in with your social account (Telegram/Google) and set a password from your profile.',
                ],
                'If an account exists for that email, a reset link has been sent.'
            );
        }

        $status = Password::sendResetLink(
            $request->only('email')
        );

        if ($status === Password::RESET_LINK_SENT) {
            return $this->successResponse(null, 'If an account exists for that email, a reset link has been sent.');
        }

        if ($status === Password::RESET_THROTTLED) {
            // Deliberately indistinguishable from the success path; the real
            // throttle state lives in the broker's storage, not the response.
            \Log::info('Password reset throttled', ['ip' => $request->ip()]);

            return $this->successResponse(null, 'If an account exists for that email, a reset link has been sent.');
        }

        if ($status === Password::INVALID_USER) {
            // F-4: unknown addresses must be indistinguishable from known
            // ones. The broker reports INVALID_USER for them; answering with
            // the same generic success prevents the 200-vs-error differential
            // from becoming an enumeration oracle (found in production E2E).
            \Log::info('Password reset requested for unknown email', ['ip' => $request->ip()]);

            return $this->successResponse(null, 'If an account exists for that email, a reset link has been sent.');
        }

        \Log::warning('Password reset broker error', ['status' => $status, 'ip' => $request->ip()]);

        return $this->serverErrorResponse('Unable to process the request. Please try again later.');
    }

    /**
     * Reset user's password using a token.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // F-4: no `exists` rule — Password::reset fails safely and
            // uniformly for unknown emails, so existence is not revealed.
            'email' => 'required|email',
            'password' => 'required|string|min:8|confirmed',
            'token' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse(
                $validator->errors()->toArray(),
                'Invalid input data.'
            );
        }

        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function ($user, $password) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'password_set_at' => now(),
                ])->save();

                $user->tokens()->delete();
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return $this->successResponse(null, 'Your password has been reset successfully!');
        }

        return $this->errorResponse('This password reset token is invalid or has expired.', 400);
    }

    /**
     * Logout user (revoke current token).
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function logout(Request $request): JsonResponse
    {
        UserActivityLog::create([
            'user_id' => $request->user()->id,
            'activity_type' => 'logout',
            'description' => 'User logged out of the system',
        ]);

        /** @var \Laravel\Sanctum\PersonalAccessToken $token */
        $token = $request->user()->currentAccessToken();
        $token->delete();

        return $this->successResponse(null, 'Successfully logged out');
    }

    /**
     * Logout user from all devices (revoke all tokens).
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return $this->successResponse(null, 'Successfully logged out from all devices');
    }
}
