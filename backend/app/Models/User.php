<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\StudentEnrollment;

/**
 * App\Models\User
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $role
 * @property bool $is_active
 * @property bool $is_premium
 * @property \Illuminate\Support\Carbon|null $premium_expires_at
 * @property string|null $google_id
 * @property int $email_verified
 * @property string|null $telegram_username
 * @property string|null $telegram_chat_id
 * @property bool $telegram_new_question_opt_in
 * @property string|null $telegram_user_id
 * @property string|null $telegram_link_code
 * @property \Illuminate\Support\Carbon|null $telegram_link_expires_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Subscription|null $activeSubscription
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ExamStudent> $examAssignments
 * @property-read int|null $exam_assignments_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ExamAttempt> $examAttempts
 * @property-read int|null $exam_attempts_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Exam> $exams
 * @property-read int|null $exams_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Notification> $notifications
 * @property-read int|null $notifications_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Question> $questions
 * @property-read int|null $questions_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\UserActivityLog> $UserActivityLogs
 * @property-read int|null $student_activity_logs_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\StudentExamPreference> $studentExamPreferences
 * @property-read int|null $student_exam_preferences_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TeacherStudent> $studentTeachers
 * @property-read int|null $student_teachers_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\SubscriptionPayment> $subscriptionPayments
 * @property-read int|null $subscription_payments_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Subscription> $subscriptions
 * @property-read int|null $subscriptions_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\TeacherStudent> $teacherStudents
 * @property-read int|null $teacher_students_count
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \Laravel\Sanctum\PersonalAccessToken> $tokens
 * @property-read int|null $tokens_count
 *
 * @method static \Database\Factories\UserFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|User newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|User query()
 * @method static \Illuminate\Database\Eloquent\Builder|User whereAvatar($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmail($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereEmailVerified($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereGoogleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereIsPremium($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereName($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePhoneNumber($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User wherePremiumExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereRole($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereTelegramChatId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereTelegramLinkCode($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereTelegramLinkExpiresAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereTelegramUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereTelegramUsername($value)
 * @method static \Illuminate\Database\Eloquent\Builder|User whereUpdatedAt($value)
 *
 * @mixin \Eloquent
 */
class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /**
     * The relationships that should always be loaded.
     * Setting to empty array to prevent automatic eager loading that could cause loops.
     */
    protected $with = [];

    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'telegram_user_id',
        'telegram_username',
        'telegram_chat_id',
        'telegram_new_question_opt_in',
        'telegram_link_code',
        'telegram_link_expires_at',
        'is_active',
        'is_premium',
        'premium_started_at',
        'premium_expires_at',
        'google_id',
        'avatar',
        'email_verified',
        'must_change_password',
        'password_set_at',
        'phone_number',
        'university',
        'university_id',
        'gender',
        'department',
        'dept_id',
        'department_id',
        'referral_code',
        'referred_by',
    ];

    /**
     * The attributes that should be hidden for serialization.
     * SECURITY: Password and tokens must always be hidden.
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'is_active' => 'boolean',
        'is_premium' => 'boolean',
        'premium_started_at' => 'datetime',
        'premium_expires_at' => 'datetime',
        'email_verified_at' => 'datetime',
        'email_verified' => 'boolean',
        'telegram_link_expires_at' => 'datetime',
        'must_change_password' => 'boolean',
        'password_set_at' => 'datetime',
        'telegram_new_question_opt_in' => 'boolean',
    ];

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        // The reset link must land on the SPA (which then calls the API),
        // mirroring the verification-link routing. Falls back to APP_URL
        // when no frontend origin is configured.
        $frontend = rtrim((string) config('app.frontend_url'), '/');
        $baseUrl = $frontend !== '' ? $frontend : (config('app.url') ?? url('/'));
        $url = $baseUrl.'/reset-password?token='.$token.'&email='.urlencode($this->email);

        $this->notify(new \App\Notifications\ResetPasswordNotification($url, $this->name));
    }

    /**
     * Check if user has premium status.
     * Premium is determined by either:
     * 1. is_premium flag with valid premium_expires_at date
     * 2. Active subscription in subscriptions table
     */
    public function isPremium(): bool
    {
        // Free-launch mode: while payments are on hold every account gets
        // premium-level access (question limits lifted, premium exams visible,
        // quiz/gaming modes unlocked). Flip the `payments_enabled` system
        // setting to true to re-enable monetization without a code deploy.
        if (! SystemSetting::paymentsEnabled()) {
            return true;
        }

        // Check legacy premium fields first
        if ($this->is_premium && $this->premium_expires_at && $this->premium_expires_at->isFuture()) {
            return true;
        }

        // Check subscription-based premium
        $sub = $this->activeSubscription();
        if (!$sub || !$sub->plan) return false;
        
        $name = strtolower($sub->plan->name);
        return str_contains($name, 'premium') || str_contains($name, 'tutorial');
    }

    /**
     * Check if user has tutorial status.
     * Tutorial is determined by an active subscription to a Tutorial plan.
     */
    public function isTutorial(): bool
    {
        $sub = $this->activeSubscription();
        return $sub && $sub->plan && stripos($sub->plan->name, 'tutorial') !== false;
    }

    /**
     * Check if user has an active subscription.
     */
    public function hasActiveSubscription(): bool
    {
        return $this->subscriptions()
            ->where('status', 'active')
            ->where('end_date', '>', now())
            ->exists();
    }

    /**
     * Get the active subscription for this user.
     */
    public function activeSubscription(): ?Subscription
    {
        return $this->subscriptions()
            ->where('status', 'active')
            ->where('end_date', '>', now())
            ->first();
    }

    /**
     * Check if user is a guest (not authenticated).
     *
     * @return bool
     */
    public static function isGuest($user)
    {
        return $user === null;
    }

    public function questions()
    {
        return $this->hasMany(Question::class, 'created_by');
    }

    public function role()
    {
        return $this->belongsTo(\App\Models\Role::class, 'role_id');
    }

    /**
     * Backward compatibility: alias for role()
     */
    public function roles()
    {
        return $this->role();
    }

    public function hasRole(string $roleSlug): bool
    {
        $role = $this->getRelationValue('role');
        if (is_string($role)) {
            return $role === $roleSlug;
        }
        return $role && $role->slug === $roleSlug;
    }

    public function hasAnyRole(array $roleSlugs): bool
    {
        $role = $this->getRelationValue('role');
        if (is_string($role)) {
            return in_array($role, $roleSlugs);
        }
        return $role && in_array($role->slug, $roleSlugs);
    }

    public function hasPermission(string $permissionSlug): bool
    {
        foreach ($this->roles as $role) {
            if ($role->permissions()->where('slug', $permissionSlug)->exists()) {
                return true;
            }
        }

        return false;
    }

    public function exams()
    {
        return $this->hasMany(Exam::class, 'created_by');
    }

    public function examAttempts()
    {
        return $this->hasMany(ExamAttempt::class, 'user_id');
    }

    public function dept()
    {
        return $this->belongsTo(Department::class, 'dept_id');
    }

    public function latestExamAttempt()
    {
        return $this->hasOne(ExamAttempt::class, 'user_id')->latestOfMany();
    }

    public function latestActivityLog()
    {
        return $this->hasOne(UserActivityLog::class, 'user_id')->latestOfMany();
    }

    public function studentExamPreferences()
    {
        return $this->hasMany(StudentExamPreference::class, 'student_id');
    }

    public function UserActivityLogs()
    {
        return $this->hasMany(UserActivityLog::class, 'user_id');
    }

    public function leaderboards()
    {
        return $this->hasMany(Leaderboard::class);
    }

    public function studyPlanNotifications()
    {
        return $this->hasMany(StudyPlanNotification::class);
    }

    /**
     * Check if user can create questions (Admin, Encoder, or Teacher).
     */
    public function canCreateQuestions(): bool
    {
        return $this->hasAnyRole(['admin', 'encoder', 'teacher']);
    }

    /**
     * Check if user is a teacher.
     */
    public function isTeacher(): bool
    {
        return $this->hasRole('teacher');
    }

    /**
     * Check if user can create exams (Admin, Encoder, or Teacher).
     */
    public function canManageExams(): bool
    {
        return $this->hasAnyRole(['admin', 'encoder', 'teacher']);
    }

    /**
     * Check if user can import students for exams (Teacher or Admin).
     */
    public function canImportStudents(): bool
    {
        return $this->hasAnyRole(['admin', 'teacher']);
    }

    /**
     * Check if user can view student results (Teacher, Admin, or Encoder).
     */
    public function canViewStudentResults(): bool
    {
        return $this->hasAnyRole(['admin', 'encoder', 'teacher']);
    }

    /**
     * Get subscription payments for this user.
     */
    public function subscriptionPayments()
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    /**
     * Get subscriptions for this user.
     */
    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    /**
     * Check if user has active premium subscription.
     */
    public function isPremiumActive(): bool
    {
        if (!$this->is_premium || !$this->premium_expires_at) {
            return false;
        }

        return $this->premium_expires_at->isFuture();
    }

    /**
     * Activate premium for user.
     * If user already has active premium, extends from the current expiry date.
     */
    public function activatePremium(int $durationDays): void
    {
        $baseDate = ($this->premium_expires_at && $this->premium_expires_at->isFuture())
            ? $this->premium_expires_at->copy()
            : now();

        $updateData = [
            'is_premium' => true,
            'premium_expires_at' => $baseDate->addDays($durationDays),
        ];

        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'premium_started_at')) {
            $updateData['premium_started_at'] = $this->premium_started_at ?? now();
        }

        $this->update($updateData);
    }

    /**
     * Deactivate premium for user.
     */
    public function deactivatePremium(): void
    {
        $this->update([
            'is_premium' => false,
            'premium_started_at' => null,
            'premium_expires_at' => null,
        ]);
    }

    /**
     * Get the notifications for the user.
     */
    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    /**
     * Get students registered by this teacher.
     */
    public function teacherStudents()
    {
        return $this->hasMany(TeacherStudent::class, 'teacher_id');
    }

    /**
     * Get teachers this student is registered with.
     */
    public function studentTeachers()
    {
        return $this->hasMany(TeacherStudent::class, 'student_id');
    }

    /**
     * Get exam assignments for this student.
     */
    public function examAssignments()
    {
        return $this->hasMany(UserExam::class, 'user_id');
    }

    /**
     * Whether the user chose a password themselves.
     *
     * Distinct from "password column is non-null": social sign-ups
     * (Telegram/Google) store a random throwaway hash the user never
     * knows. password_set_at is the lockout-protection source of truth.
     */
    public function hasPassword(): bool
    {
        return $this->password_set_at !== null;
    }

    /**
     * Check if user has linked their Telegram account.
     */
public function hasLinkedTelegram(): bool
    {
        // Auth identity lives in telegram_accounts; the users.telegram_chat_id
        // fallback covers users linked before that table existed.
        return $this->telegramAccount()->exists()
            || ! empty($this->telegram_user_id)
            || ! empty($this->telegram_chat_id);
    }

    /**
     * The Telegram authentication identity for this user (if linked).
     */
    public function telegramAccount()
    {
        return $this->hasOne(\App\Models\TelegramAccount::class);
    }

    /**
     * Whether the user's email address has been verified.
     *
     * Reads the real timestamp column, falling back to the legacy boolean
     * during the deprecation window.
     */
    public function hasVerifiedEmail(): bool
    {
        if ($this->email_verified_at !== null) {
            return true;
        }

        return (bool) ($this->email_verified ?? false);
    }

    /**
     * Generate a new 6-digit Telegram link code.
     */
    public function generateTelegramLinkCode(): string
    {
        $code = str_pad(random_int(100000, 999999), 6, '0', STR_PAD_LEFT);

        $this->update([
            'telegram_link_code' => $code,
            'telegram_link_expires_at' => now()->addMinutes(30),
        ]);

        return $code;
    }

    /**
     * Get study plans for this student.
     */
    public function studyPlans()
    {
        return $this->hasMany(StudyPlan::class, 'student_id');
    }

    /**
     * Get points ledger entries for this user.
     */
    public function pointsLedger()
    {
        return $this->hasMany(PointsLedger::class);
    }

    /**
     * Get activity sessions for this user.
     */
    public function activitySessions()
    {
        return $this->hasMany(UserActivitySession::class);
    }

    /**
     * Get fraud logs for this user.
     */
    public function fraudLogs()
    {
        return $this->hasMany(FraudLog::class);
    }

    /**
     * Get rewards for this user.
     */
    public function rewards()
    {
        return $this->hasMany(UserReward::class);
    }

    /**
     * Get leaderboard snapshots for this user.
     */
    public function leaderboardSnapshots()
    {
        return $this->hasMany(LeaderboardSnapshot::class);
    }

    /**
     * Get the university this user belongs to.
     */
    public function university()
    {
        return $this->belongsTo(University::class);
    }

    /**
     * Get the department this user belongs to.
     */
    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * Academic organization enrollments for this user.
     */
    public function enrollments()
    {
        return $this->hasMany(StudentEnrollment::class, 'user_id');
    }

    public function activeEnrollment()
    {
        return $this->hasOne(StudentEnrollment::class, 'user_id')->where('enrollment_status', 'active')->latestOfMany();
    }

    /**
     * Get university reviews by this user.
     */
    public function universityReviews()
    {
        return $this->hasMany(UniversityReview::class);
    }

    /**
     * Get the promoter profile for this user.
     */
    public function promoterProfile()
    {
        return $this->hasOne(PromoterProfile::class);
    }

    /**
     * Check if user has promoter role.
     */
    public function isPromoter(): bool
    {
        return $this->hasRole('promoter');
    }

    /**
     * Get the user who referred this user.
     */
    public function referrer()
    {
        return $this->belongsTo(User::class, 'referred_by');
    }

    /**
     * Get users referred by this user.
     */
    public function referrals()
    {
        return $this->hasMany(User::class, 'referred_by');
    }

    /**
     * Get total points for this user.
     */
    public function getTotalPointsAttribute(): int
    {
        return $this->pointsLedger()->sum('points');
    }

    /**
     * Generate a unique referral code for this user.
     */
    public function generateReferralCode(): string
    {
        if ($this->referral_code) {
            return $this->referral_code;
        }

        do {
            $code = strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));
        } while (User::where('referral_code', $code)->exists());

        $this->update(['referral_code' => $code]);
        return $code;
    }

    /**
     * Get referral link for this user.
     */
    public function getReferralLinkAttribute(): string
    {
        $code = $this->referral_code ?? $this->generateReferralCode();
        return url('/referral/register?code=' . $code);
    }

    /**
     * Get active rewards for this user.
     */
    public function getActiveRewards()
    {
        return $this->rewards()->active()->get();
    }

    /**
     * Check if user has any active premium rewards.
     */
    public function hasActivePremiumReward(): bool
    {
        return $this->rewards()->active()->where('reward_type', 'like', 'premium_%')->exists();
    }
}
