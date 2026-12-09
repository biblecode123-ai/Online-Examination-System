<?php

namespace App\Models;

use App\Models\ExamMode;
use App\Traits\DeltaSyncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * App\Models\Exam
 *
 * @property int $id
 * @property string $exam_title
 * @property string|null $description
 * @property string|null $password
 * @property int $category_id
 * @property bool $is_active
 * @property bool $is_daily_quiz
 * @property \Illuminate\Support\Carbon|null $quiz_date
 * @property int $total_time
 * @property int $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\ExamCategory $category
 * @property-read \App\Models\User $createdBy
 * @property-read \App\Models\User $creator
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\ExamAttempt> $examAttempts
 * @property-read int|null $exam_attempts_count
 * @property-read string $exam_type_label
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\Question> $questions
 * @property-read int|null $questions_count
 *
 * @method static \Illuminate\Database\Eloquent\Builder|Exam active()
 * @method static \Database\Factories\ExamFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder|Exam inactive()
 * @method static \Illuminate\Database\Eloquent\Builder|Exam newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Exam newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|Exam onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|Exam query()
 * @method static \Illuminate\Database\Eloquent\Builder|Exam since(\Carbon\Carbon $lastSyncTime)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereCategoryId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereCreatedBy($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereExamTitle($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereIsActive($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereIsDailyQuiz($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam wherePassword($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereQuizDate($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereTotalTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|Exam withTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|Exam withoutTrashed()
 *
 * @mixin \Eloquent
 */
class Exam extends Model
{
    use HasFactory, DeltaSyncable, SoftDeletes;

    protected $fillable = [
        'exam_title',
        'academic_year',
        'description',
        'category_id',
        'department_id',
        'academic_assignment',
        'course_id',
        'password',
        'total_time',
        'passing_percentage',
        'created_by',
        'is_active',
        'is_premium',
        'audience',
        'active_from',
        'active_until',
        'league_id',
        'real_exam_settings',
        'lifecycle_status',
        'lifecycle_changed_at',
    ];

    protected $casts = [
        'total_time' => 'integer',
        'deleted_at' => 'datetime',
        'is_active' => 'boolean',
        'is_premium' => 'boolean',
        'active_from' => 'datetime',
        'active_until' => 'datetime',
        'real_exam_settings' => 'array',
        'academic_assignment' => 'array',
        'lifecycle_changed_at' => 'datetime',
    ];

    protected $hidden = [
        'password',
        'exam_password_hash',
    ];

    /**
     * The attributes that should be default values.
     * Quiz System: All exams are premium-only with 24-minute time limit
     */
    protected $attributes = [
        'is_active' => true,
        'is_premium' => true,  // All quizzes are premium-only
        'total_time' => 1440,  // 24 minutes in seconds
    ];

    /**
     * Keep the audience value consistent with the legacy is_premium flag.
     * The DB default is 'public'; code paths that pass is_premium explicitly
     * (seeders, scripts, bulk imports) must not accidentally become premium.
     */
    protected static function booted(): void
    {
        static::creating(function (Exam $exam) {
            if ($exam->audience === null) {
                $exam->audience = $exam->is_premium ? 'premium' : 'public';
            }
        });
    }

    /**
     * Get the columns to sync for delta sync.
     * Only returns essential columns to minimize data transfer.
     */
    /**
     * -----------------------------------------------------------------------
     * Lifecycle (Real Exam status workflow)
     * -----------------------------------------------------------------------
     * draft -> ready -> started -> completed, with cancel (ready/started ->
     * cancelled) and archive (completed/cancelled -> archived).
     * RealExamService refuses to start an attempt unless the exam is
     * 'started'; legacy rows were backfilled to 'started' by migration
     * 2026_10_19_000001.
     */
    public const LIFECYCLE_DRAFT = 'draft';
    public const LIFECYCLE_READY = 'ready';
    public const LIFECYCLE_STARTED = 'started';
    public const LIFECYCLE_COMPLETED = 'completed';
    public const LIFECYCLE_CANCELLED = 'cancelled';
    public const LIFECYCLE_ARCHIVED = 'archived';

    public const LIFECYCLE_TRANSITIONS = [
        self::LIFECYCLE_DRAFT => [self::LIFECYCLE_READY],
        self::LIFECYCLE_READY => [self::LIFECYCLE_STARTED, self::LIFECYCLE_DRAFT, self::LIFECYCLE_CANCELLED],
        self::LIFECYCLE_STARTED => [self::LIFECYCLE_COMPLETED, self::LIFECYCLE_CANCELLED],
        self::LIFECYCLE_COMPLETED => [self::LIFECYCLE_ARCHIVED],
        self::LIFECYCLE_CANCELLED => [self::LIFECYCLE_ARCHIVED],
        self::LIFECYCLE_ARCHIVED => [],
    ];

    public function isLifecycleStatus(string $status): bool
    {
        return (string) $this->lifecycle_status === $status;
    }

    /** Whether the teacher has opened this exam for attempts. */
    public function isOpenForAttempts(): bool
    {
        return $this->isLifecycleStatus(self::LIFECYCLE_STARTED);
    }

    /** Whether a transition to $status is legal from the current status. */
    public function canTransitionTo(string $status): bool
    {
        $allowed = self::LIFECYCLE_TRANSITIONS[$this->lifecycle_status] ?? [];

        return in_array($status, $allowed, true);
    }

    /**
     * Quiz System: Scope for premium-only exams
     */
    public function scopePremiumOnly($query)
    {
        return $query->where('is_premium', true);
    }

    /**
     * Quiz System: Scope for quiz category exams
     */
    public function scopeQuizCategory($query)
    {
        return $query->whereHas('category', function ($q) {
            $q->whereIn('slug', ['daily-quiz', 'weekly-quiz', 'monthly-quiz']);
        });
    }

    /**
     * Quiz System: Check if user has already attempted this quiz
     */
    public function hasUserAttempted(int $userId): bool
    {
        return ExamAttempt::where('user_id', $userId)
            ->where('exam_id', $this->id)
            ->exists();
    }

    /**
     * Quiz System: Get user's attempt for this quiz
     */
    public function getUserAttempt(int $userId): ?ExamAttempt
    {
        return ExamAttempt::where('user_id', $userId)
            ->where('exam_id', $this->id)
            ->first();
    }

    public function getSyncColumns(): array
    {
        return [
            'id',
            'exam_title',
            'category_id',
            'total_time',
            'created_by',
            'audience',
            'created_at',
            'updated_at',
        ];
    }

    public function category()
    {
        return $this->belongsTo(ExamCategory::class, 'category_id');
    }

    /**
     * The optional League this Quiz contributes to (null for non-quiz exams
     * or quizzes without a league).
     */
    public function league()
    {
        return $this->belongsTo(League::class, 'league_id');
    }

    /**
     * Whether this exam IS a Quiz (canonical category slug 'quiz').
     * All quiz-specific behavior keys off this single source of truth.
     */
    public function isQuiz(): bool
    {
        return $this->category && $this->category->isQuizCategory();
    }

    /**
     * Availability of the QUIZ WINDOW (active_from → active_until) — the
     * period during which students may START the quiz. This is entirely
     * separate from total_time (how long the student has after starting).
     * Non-quiz exams have no window and are always 'active' here.
     */
    public function availabilityStatus(): string
    {
        if (! $this->isQuiz()) {
            return 'active';
        }

        $now = now();
        if ($this->active_from && $now->lt($this->active_from)) {
            return 'upcoming';
        }
        if ($this->active_until && $now->gt($this->active_until)) {
            return 'expired';
        }

        return 'active';
    }

    public function department()
    {
        return $this->belongsTo(Department::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Alias for createdBy relationship for backward compatibility
     */
    /** Teachers assigned to supervise this examination (invigilation module). */
    public function invigilators()
    {
        return $this->hasMany(\App\Models\ExamInvigilator::class, 'exam_id');
    }

    /** Official supervision reports for this examination. */
    public function invigilationReports()
    {
        return $this->hasMany(\App\Models\ExamInvigilatorReport::class, 'exam_id');
    }

    /** Reported examination incidents for this examination. */
    public function incidents()
    {
        return $this->hasMany(\App\Models\ExamIncident::class, 'exam_id');
    }

    /** Student attendance recorded by invigilators. */
    public function attendanceRecords()
    {
        return $this->hasMany(\App\Models\ExamAttendance::class, 'exam_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function questions()
    {
        return $this->belongsToMany(Question::class, 'exam_questions', 'exam_id', 'question_id')
            ->withPivot('order_number', 'points')
            ->orderByPivot('order_number');
    }

    /**
     * Students explicitly assigned to this exam (audience = specific).
     */
    public function audienceAssignments()
    {
        return $this->morphMany(AudienceAssignment::class, 'audienceable');
    }

    /**
     * Whether the given user is explicitly assigned to this exam.
     */
    public function isAssignedToUser(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        return $this->audienceAssignments()->where('user_id', $user->id)->exists();
    }

    /**
     * Sync the assigned students (audience = specific).
     */
    public function syncAudienceUsers(array $userIds = []): void
    {
        $this->audienceAssignments()->delete();

        foreach (array_unique(array_filter(array_map('intval', $userIds))) as $userId) {
            $this->audienceAssignments()->create(['user_id' => $userId]);
        }
    }


    /**
     * Get the shuffle settings for this exam.
     */
    public function shuffleSettings()
    {
        return $this->hasOne(ExamShuffleSettings::class, 'exam_id');
    }

    /**
     * Get the question shuffle rules for this exam.
     */
    public function questionShuffleRules()
    {
        return $this->hasMany(QuestionShuffleRule::class, 'exam_id');
    }

    public function examAttempts()
    {
        return $this->hasMany(ExamAttempt::class, 'exam_id');
    }

    /**
     * Get all of the exam's instructions.
     */
    public function instructions()
    {
        return $this->morphMany(Instruction::class, 'context');
    }

    /**
     * Get the sections for this exam.
     */
    public function sections()
    {
        return $this->hasMany(ExamSection::class, 'exam_id')->ordered();
    }

    /**
     * Get the question groups for this exam.
     */
    public function questionGroups()
    {
        return $this->hasMany(QuestionGroup::class);
    }

    public function userExams()
    {
        return $this->hasMany(UserExam::class, 'exam_id');
    }

    public function questionStats()
    {
        return $this->hasMany(QuestionStat::class, 'exam_id');
    }

    /**
     * Check if this exam is a gaming mode exam.
     * Identified by category slug = 'gaming'
     */
    public function isGaming(): bool
    {
        return $this->category && $this->category->slug === 'gaming';
    }

    /*
     * ─── Attempt Modes ───────────────────────────────────────────────
     *
     * An exam may explicitly configure which attempt modes it supports
     * (exam_allowed_modes pivot). When unconfigured, the category-derived
     * defaults (ExamCategory::getAllowedModes()) remain in force so legacy
     * exams keep their current behavior.
     */

    /**
     * Canonical mode name for any client-supplied alias.
     * 'real-exam', 'real_exam', 'realexam', 'real_state' → 'real_state' (catalog name).
     */
    public static function normalizeModeName(?string $mode): ?string
    {
        if ($mode === null) {
            return null;
        }

        $name = strtolower(trim(str_replace(['-', ' '], '_', $mode)));
        // A stray double space/hyphen ("REAL  STATE") turned into 'real__state'
        // and silently failed to match any alias; collapse repeated separators.
        $name = preg_replace('/_+/', '_', $name);

        return match ($name) {
            // 'real-mode' normalizes to 'real_mode' above, so it must be
            // listed too — otherwise the real-mode page can never start.
            'realexam', 'real_exam', 'real_mode', 'real_state' => 'real_state',
            'study', 'test', 'gaming' => $name,
            default => $name,
        };
    }

    /**
     * Modes explicitly configured for this exam (pivot).
     */
    public function allowedModes()
    {
        return $this->belongsToMany(ExamMode::class, 'exam_allowed_modes', 'exam_id', 'exam_mode_id')
            ->withTimestamps();
    }

    /**
     * Effective allowed mode names for this exam: explicit pivot
     * configuration wins; otherwise fall back to the category defaults.
     *
     * @return string[] Catalog names (study, test, gaming, real_state).
     */
    public function getAllowedModeNames(): array
    {
        $configured = $this->allowedModes->pluck('name')->all();

        if (!empty($configured)) {
            return $configured;
        }

        try {
            return $this->category?->getAllowedModes() ?? ['test', 'study'];
        } catch (\Throwable $e) {
            return ['test', 'study'];
        }
    }

    /**
     * Replace this exam's explicit mode configuration.
     * Validated against the exam_modes catalog; empty array clears
     * the configuration (reverting to category defaults).
     */
    public function syncAllowedModes(array $modeNames): void
    {
        $ids = ExamMode::query()
            ->whereIn('name', array_map(
                fn ($m) => self::normalizeModeName((string) $m),
                $modeNames
            ))
            ->pluck('id');

        if ($ids->count() !== count(array_unique($modeNames))) {
            throw new \InvalidArgumentException('One or more allowed modes do not exist in the exam_modes catalog.');
        }

        $this->allowedModes()->sync($ids);
    }

    /**
     * Scope to filter only active exams.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Scope to filter inactive exams (for admin).
     */
    public function scopeInactive($query)
    {
        return $query->where('is_active', false);
    }

    /**
     * Get the display label for the exam category.
     */
    public function getExamTypeLabelAttribute(): string
    {
        return $this->category ? $this->category->name : 'Unknown';
    }

    /**
     * Check if this exam has questions attached.
     */
    public function hasQuestions(): bool
    {
        return $this->questions()->count() > 0;
    }

    /**
     * Get available questions for daily quiz import.
     */
    public function getQuestionsForDailyQuiz()
    {
        return $this->questions()
            ->with(['questionOptions', 'topic'])
            ->get();
    }

    /**
     * Check if this exam is a time-limited quiz
     */
    public function isTimeLimitedQuiz(): bool
    {
        return $this->category && $this->category->isTimeLimitedQuiz();
    }

    /**
     * Get the effective time limit for this exam
     */
    public function getEffectiveTimeLimit(): ?int
    {
        // If exam has its own time limit, use it
        if ($this->total_time) {
            return $this->total_time;
        }

        // Otherwise use category time limit if available
        if ($this->category && $this->category->time_limit_minutes) {
            return $this->category->time_limit_minutes;
        }

        return null;
    }

    /**
     * Check if this exam has countdown enabled
     */
    public function hasCountdownEnabled(): bool
    {
        return $this->category && $this->category->hasCountdownEnabled();
    }

    /**
     * Get remaining time for this exam's countdown
     */
    public function getRemainingTimeSeconds(): ?int
    {
        if (! $this->hasCountdownEnabled()) {
            return null;
        }

        $categoryEndTime = $this->category->getNextEndTime();

        return $categoryEndTime ? $categoryEndTime->diffInSeconds(now()) : null;
    }

    /**
     * Check if the exam time has expired
     */
    public function isTimeExpired(): bool
    {
        $remainingTime = $this->getRemainingTimeSeconds();

        return $remainingTime !== null && $remainingTime <= 0;
    }

    /**
     * C-1 Timer normalization: the attempt engine's canonical duration in
     * SECONDS. Academic exams (120/180) store total_time in MINUTES; legacy
     * quiz categories (600) store SECONDS. Both are honored via the unit flag.
     */
    public function getDurationSeconds(): int
    {
        $limit = $this->getEffectiveTimeLimit() ?? 1440;

        return $this->hasSecondsTimeLimit() ? $limit : $limit * 60;
    }

    /**
     * C-1: legacy quiz categories set total_time in SECONDS (e.g. 600 = 10 min);
     * academic exams use MINUTES (e.g. 120 = 2 hours). The flag lives on the
     * category so it migrates with the catalog, not with per-exam edits.
     */
    public function hasSecondsTimeLimit(): bool
    {
        return (bool) ($this->category?->time_limit_unit_seconds ?? false);
    }

    /**
     * The authoritative expiry timestamp for an attempt started at $start.
     */
    public function getExpiresAtFor(?\Illuminate\Support\Carbon $start = null): \Illuminate\Support\Carbon
    {
        return ($start ?? now())->copy()->addSeconds($this->getDurationSeconds());
    }
}
