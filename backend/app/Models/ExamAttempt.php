<?php

namespace App\Models;

use App\Traits\DeltaSyncable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * App\Models\ExamAttempt
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $session_id
 * @property int $exam_id
 * @property int|null $exam_mode_id
 * @property string|null $score
 * @property int|null $correct_answers
 * @property int|null $wrong_answers
 * @property int|null $skipped_answers
 * @property int|null $time_taken
 * @property \Illuminate\Support\Carbon|null $start_time
 * @property \Illuminate\Support\Carbon|null $end_time
 * @property int $extra_time_used
 * @property bool $time_expired
 * @property string $status
 * @property int|null $total_questions
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $deleted_at
 * @property-read \App\Models\Exam $exam
 * @property-read \App\Models\ExamMode|null $examMode
 * @property-read \App\Models\User|null $user
 * @property-read \Illuminate\Database\Eloquent\Collection<int, \App\Models\StudentAnswer> $studentAnswers
 * @property-read int|null $student_answers_count
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt onlyTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt query()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt since(\Carbon\Carbon $lastSyncTime)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereCorrectAnswers($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereDeletedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereEndTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereExamId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereExamModeId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereExtraTimeUsed($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereScore($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereSessionId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereSkippedAnswers($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereStartTime($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereStatus($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereUserId($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereTimeExpired($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereTimeTaken($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereTotalQuestions($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt whereWrongAnswers($value)
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt withTrashed()
 * @method static \Illuminate\Database\Eloquent\Builder|ExamAttempt withoutTrashed()
 * @mixin \Eloquent
 */
class ExamAttempt extends Model
{
    use HasFactory, DeltaSyncable;

    protected $fillable = [
        'user_id',
        'exam_id',
        'exam_mode_id',
        'score',
        'start_time',
        'expires_at',
        'end_time',
        'completed_at',
        'session_id',
        'extra_time_used',
        'time_expired',
        'status',
        'total_questions',
        'correct_answers',
        'wrong_answers',
        'skipped_answers',
        'time_taken',
        'source',
        'points',
        'current_question_index',
        'attempt_status',
        'attempt_number',
        'session_token_hash',
        'last_activity_at',
        'violation_count',
        'violation_score',
        'auto_submitted_at',
        'question_order',
        'pass_mark',
        'passed',
        // Question subset this attempt may cover (null = the whole exam).
        // Set when the access rules cap the attempt, e.g. a non-Premium
        // student on a Premium exam in a Premium-eligible department.
        'access_question_ids',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'start_time' => 'datetime',
        'end_time' => 'datetime',
        'expires_at' => 'datetime',
        'completed_at' => 'datetime',
        'extra_time_used' => 'integer',
        'time_expired' => 'boolean',
        'deleted_at' => 'datetime',
        'points' => 'integer',
        'current_question_index' => 'integer',
        'pass_mark' => 'integer',
        'passed' => 'boolean',
        'last_activity_at' => 'datetime',
        'auto_submitted_at' => 'datetime',
        'question_order' => 'array',
        'access_question_ids' => 'array',
        'violation_count' => 'integer',
        'violation_score' => 'integer',
        'attempt_number' => 'integer',
    ];

    /**
     * Get the columns to sync for delta sync.
     * Only returns essential columns to minimize data transfer.
     */
    public function getSyncColumns(): array
    {
        return [
            'id',
            'user_id',
            'exam_id',
            'exam_mode_id',
            'score',
            'start_time',
            'end_time',
            'status',
            'total_questions',
            'correct_answers',
            'wrong_answers',
            'skipped_answers',
            'time_taken',
            'created_at',
            'updated_at',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Get the exam mode (study, test, gaming, real_state).
     */
    public function examMode()
    {
        return $this->belongsTo(ExamMode::class, 'exam_mode_id');
    }

    public function exam()
    {
        return $this->belongsTo(Exam::class, 'exam_id');
    }

    public function studentAnswers()
    {
        return $this->hasMany(StudentAnswer::class, 'attempt_id');
    }

    public function events(): Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(\App\Models\ExamAttemptEvent::class, 'attempt_id');
    }

    public function flags()
    {
        return $this->hasMany(QuestionFlag::class, 'attempt_id');
    }

    public function markCompleted(): void
    {
        $this->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);
    }

    public function isInProgress(): bool
    {
        return $this->status === 'started' || $this->status === 'in_progress';
    }

    public function getTimeElapsed(): int
    {
        return now()->diffInSeconds($this->start_time ?? $this->created_at);
    }
    public function hasTimeExpired(): bool
    {
        if ($this->expires_at) {
            return now()->gte($this->expires_at);
        }

        // Fallback for legacy attempts without expires_at: derive and persist it
        $expiresAt = $this->exam?->getExpiresAtFor($this->start_time ?? $this->created_at);
        if ($expiresAt && ($this->status === 'started' || $this->status === 'in_progress')) {
            $this->forceFill(['expires_at' => $expiresAt])->saveQuietly();
        }

        return now()->gte($expiresAt ?? now()->addMinute());
    }

    public function getRemainingTime(): int
    {
        if (! $this->expires_at && in_array($this->status, ['started', 'in_progress'], true)) {
            $this->hasTimeExpired(); // triggers derivation + persistence
        }

        return $this->expires_at
            ? max(0, now()->diffInSeconds($this->expires_at, false))
            : 0;
    }

    public function getExpiresAt(): ?\Illuminate\Support\Carbon
    {
        return $this->expires_at;
    }



    public function getEffectivePassMark(): float
    {
        return (float) ($this->pass_mark ?? $this->exam?->passing_percentage ?? 50);
    }

    public function getEffectivePassed(): bool
    {
        if ($this->passed !== null) {
            return (bool) $this->passed;
        }
        $score = (float) ($this->score ?? 0);
        return $score >= $this->getEffectivePassMark();
    }
}
