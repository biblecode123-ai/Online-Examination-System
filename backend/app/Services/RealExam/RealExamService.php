<?php

namespace App\Services\RealExam;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamAttemptEvent;
use App\Models\Question;
use App\Services\ExamSubmissionService;
use App\Support\RealExamEventTypes;
use Illuminate\Support\Facades\DB;

/**
 * Real Exam Mode — server-authoritative attempt lifecycle.
 *
 * The existing exam domain (exams / exam_questions / exam_attempts /
 * student_answers + ExamSubmissionService grading) is reused; this service
 * adds only the Real Exam policy layer: password gate, attempt limit,
 * single active session, stable per-attempt randomization, violation
 * accounting, and auto-finalization on expiry or threshold.
 */
final class RealExamService
{
    /**
     * Whether this exam is a Real Exam (category-resolved, never an ID).
     */
    public static function isRealExam(Exam $exam): bool
    {
        return (string) $exam->category?->slug === 'real-exam' || (bool) $exam->category?->is_real_exam;
    }

    /**
     * Gate for teacher-governed Real Exams (exams.lifecycle_status set).
     *
     * Draft exams are invisible (404), Ready exams are visible-but-not-
     * startable (403), Completed exams reject new attempts (403), and
     * Started exams additionally require an explicit assignment.
     * Legacy real exams (lifecycle NULL) pass through untouched.
     *
     * @return array{0:int,1:string}|null [httpStatus, message] or null when allowed
     */
    private static function teacherLifecycleGate(Exam $exam, $user): ?array
    {
        if ($exam->lifecycle_status === null) {
            return null;
        }

        switch ($exam->lifecycle_status) {
            case \App\Support\ExamLifecycle::DRAFT:
                return [404, 'Real exam not found.'];

            case \App\Support\ExamLifecycle::READY:
                return [403, 'This exam has not started yet. Your teacher will open it when the session begins.'];

            case \App\Support\ExamLifecycle::COMPLETED:
                return [403, 'This exam is closed. No new attempts can be accepted.'];

            case \App\Support\ExamLifecycle::STARTED:
                if (! \App\Support\ExamLifecycle::isStudentAssigned($exam, $user)) {
                    return [403, 'You are not assigned to this exam. Contact your teacher if you believe this is an error.'];
                }

                return null;
        }

        return null;
    }

    /**
     * Verify password + window + eligibility without creating anything.
     *
     * @return array{0:bool,1:int,2:string} [ok, httpStatus, message]
     */
    public static function preflight(Exam $exam, $user, string $password): array
    {
        if (! self::isRealExam($exam)) {
            return [false, 404, 'Real exam not found.'];
        }

        // Teacher-governed real exams: lifecycle (draft/ready/started/
        // completed) + explicit assignment are checked BEFORE the generic
        // is_active flag so students get an accurate reason.
        $gate = self::teacherLifecycleGate($exam, $user);
        if ($gate !== null) {
            return [false, $gate[0], $gate[1]];
        }

        if (! $exam->is_active) {
            return [false, 403, 'This exam is not currently available.'];
        }

        // Lifecycle gate: a Real Exam must be explicitly Started by its
        // teacher (or admin) before any attempt may begin. 'ready' means
        // prepared and assigned but not yet open; cancelled/completed/
        // archived exams never open.
        $lifecycle = (string) ($exam->lifecycle_status ?? Exam::LIFECYCLE_STARTED);
        if ($lifecycle !== Exam::LIFECYCLE_STARTED) {
            $messages = [
                Exam::LIFECYCLE_DRAFT => 'This exam is not ready yet.',
                Exam::LIFECYCLE_READY => 'This exam has not been started by the examiner yet. Please wait for the exam to begin.',
                Exam::LIFECYCLE_COMPLETED => 'This exam has been closed and can no longer be started.',
                Exam::LIFECYCLE_CANCELLED => 'This exam has been cancelled.',
                Exam::LIFECYCLE_ARCHIVED => 'This exam is no longer available.',
            ];

            return [false, 403, $messages[$lifecycle] ?? 'This exam is not currently available.'];
        }

        // Assignment gate: when a teacher has explicitly assigned students to
        // this exam, only those students may take it. Exams with zero
        // assignment rows keep their existing department-level visibility.
        $hasAssignments = \App\Models\ExamStudent::where('exam_id', $exam->id)
            ->where('is_active', true)
            ->exists();

        if ($hasAssignments && ! \App\Models\ExamStudent::where('exam_id', $exam->id)
            ->where('student_id', $user->id)
            ->where('is_active', true)
            ->exists()) {
            return [false, 403, 'You are not assigned to this exam.'];
        }

        // Department eligibility: the exam must be assigned to a department,
        // and the student must belong to that same department.
        if ($exam->department_id && (int) ($user->department_id ?? 0) !== (int) $exam->department_id) {
            return [false, 403, 'You are not eligible for this exam. It is restricted to a specific department.'];
        }

        $now = now();
        if ($exam->active_from && $now->lt($exam->active_from)) {
            return [false, 403, 'This exam is not open yet.'];
        }
        if ($exam->active_until && $now->gt($exam->active_until)) {
            return [false, 403, 'This exam window has closed.'];
        }

        // Skip password verification when the exam has no password set.
        if (RealExamPasswordService::requiresPassword($exam)) {
            if (! RealExamPasswordService::verify($exam, $password)) {
                return [false, 422, 'Incorrect exam password.'];
            }
        }

        return [true, 200, ''];
    }

    /**
     * Transactional attempt start. Rejects when the attempt limit is reached
     * or an active session already exists. Race-safe: the active-session
     * check re-runs inside the transaction against a locked exam row.
     *
     * @return array{0:int,1:array<string,mixed>|null,2:?string}
     */
    public static function start(Exam $exam, $user): array
    {
        $settings = new RealExamSettings($exam);

        return DB::transaction(function () use ($exam, $user, $settings) {

            // Lock the exam row: parallel start requests serialize here, so
            // the limit/active-session checks below cannot both pass.
            $lockedExam = Exam::whereKey($exam->id)->lockForUpdate()->first();

            // Re-run the teacher lifecycle gate against the LOCKED row so a
            // concurrent teacher completion/transition can never be raced.
            $gate = self::teacherLifecycleGate($lockedExam, $user);
            if ($gate !== null) {
                return [$gate[0], null, $gate[1]];
            }

            // Resume-first: an existing active session (e.g. page refresh)
            // is resumed, never counted against the attempt limit.
            $active = ExamAttempt::where('exam_id', $exam->id)
                ->where('user_id', $user->id)
                ->where('attempt_status', 'active')
                ->lockForUpdate()
                ->first();

            if ($active) {
                return [409, null, 'You already have an active session for this exam. Resume it instead.'];
            }

            $used = ExamAttempt::where('exam_id', $exam->id)
                ->where('user_id', $user->id)
                ->whereIn('attempt_status', ['active', 'submitted', 'completed', 'graded'])
                ->count();

            if ($used >= $settings->attemptLimit()) {
                return [403, null, 'Attempt limit reached for this exam.'];
            }


            $usedActive = ExamAttempt::where('exam_id', $exam->id)
                ->where('user_id', $user->id)
                ->whereIn('attempt_status', ['active', 'submitted', 'completed', 'graded'])
                ->count();

            $attempt = ExamAttempt::create([
                'exam_id' => $exam->id,
                'user_id' => $user->id,
                'mode' => 'test',
                'source' => 'real_exam',
                'exam_mode_id' => optional(\App\Models\ExamMode::where('name', 'real_state')->first())->id
                    ?? optional(\App\Models\ExamMode::first())->id,
                'attempt_number' => $usedActive + 1,
                'status' => 'started',
                'attempt_status' => 'active',
                'total_questions' => (int) DB::table('exam_questions')->where('exam_id', $exam->id)->count(),
                'start_time' => now(),
                'expires_at' => $exam->getExpiresAtFor(now()),
                'last_activity_at' => now(),
                'session_token_hash' => hash('sha256', $token = self::newSessionToken()),
            ]);

            // Stable per-attempt question ordering (spec: refresh keeps order).
            $order = self::questionOrderFor($lockedExam, $settings);
            $attempt->forceFill(['question_order' => $order])->save();

            self::logEvent($attempt, $user, RealExamEventTypes::EXAM_STARTED, [
                'attempt_number' => $attempt->attempt_number,
            ]);

            return [200, [
                'attempt_id' => $attempt->id,
                'session_token' => $token,
                'attempt_number' => $attempt->attempt_number,
                'started_at' => $attempt->start_time?->toIso8601String(),
                'expires_at' => $attempt->expires_at?->toIso8601String(),
                'remaining_seconds' => max(0, now()->diffInSeconds($attempt->expires_at, false)),
                'total_questions' => $attempt->total_questions,
                'settings' => $settings->toPublicArray(),
            ], null];
        });
    }

    /** Deterministic per-attempt question order (stable across refreshes). */
    private static function questionOrderFor(Exam $exam, RealExamSettings $settings): array
    {
        $ids = DB::table('exam_questions')
            ->where('exam_id', $exam->id)
            ->orderBy('order_number')
            ->pluck('question_id')
            ->map(fn ($v) => (int) $v)
            ->all();

        if (! $settings->randomizeQuestions() || count($ids) < 2) {
            return $ids;
        }

        // The shuffled order is persisted on the attempt row, so it is
        // stable for this attempt across refreshes (storage, not re-derivation).
        shuffle($ids);

        return $ids;
    }

    /** Fresh opaque session token (returned once; only its hash is stored). */
    public static function newSessionToken(): string
    {
        return bin2hex(random_bytes(32));
    }
    /**
     * Resume an active attempt: validates ownership, liveness, and expiry.
     * The timer is never reset — expires_at is authoritative.
     *
     * @return array{0:int,1:array<string,mixed>|null,2:?string}
     */
    public static function resume(ExamAttempt $attempt, $user): array
    {
        if ((int) $attempt->user_id !== (int) $user->id) {
            return [403, null, 'Unauthorized'];
        }

        if ($attempt->attempt_status !== 'active') {
            return [422, null, 'This attempt is no longer active.'];
        }

        if ($attempt->hasTimeExpired()) {
            self::finalizeExpired($attempt);

            return [422, null, 'This attempt has expired and was finalized.'];
        }

        $attempt->forceFill(['last_activity_at' => now()])->saveQuietly();
        self::logEvent($attempt, $user, RealExamEventTypes::EXAM_RESUMED, []);

        $settings = new RealExamSettings($attempt->exam);

        return [200, [
            'attempt_id' => $attempt->id,
            'attempt_number' => $attempt->attempt_number,
            'started_at' => $attempt->start_time?->toIso8601String(),
            'expires_at' => $attempt->expires_at?->toIso8601String(),
            'remaining_seconds' => $attempt->getRemainingTime(),
            'total_questions' => $attempt->total_questions,
            'settings' => $settings->toPublicArray(),
        ], null];
    }

    /**
     * Idempotent answer autosave. Network retries cannot duplicate rows.
     */
    public static function saveAnswer(ExamAttempt $attempt, $user, int $questionId, ?int $optionId, ?string $answerText): array
    {
        if ((int) $attempt->user_id !== (int) $user->id) {
            return [403, null, 'Unauthorized'];
        }

        if ($attempt->attempt_status === 'locked') {
            return [423, null, 'This attempt is locked. Re-enter your account password to continue.'];
        }

        if ($attempt->attempt_status !== 'active') {
            return [422, null, 'This attempt is no longer active.'];
        }

        if ($attempt->hasTimeExpired()) {
            self::finalizeExpired($attempt);

            return [422, null, 'Time is up - the attempt was finalized.'];
        }

        $inExam = DB::table('exam_questions')
            ->where('exam_id', $attempt->exam_id)
            ->where('question_id', $questionId)
            ->exists();
        if (! $inExam) {
            return [422, null, 'Question does not belong to this exam.'];
        }

        if ($optionId !== null) {
            $validOption = DB::table('question_options')
                ->where('id', $optionId)
                ->where('question_id', $questionId)
                ->exists();
            if (! $validOption) {
                return [422, null, 'Option does not belong to this question.'];
            }
        }

        return DB::transaction(function () use ($attempt, $user, $questionId, $optionId, $answerText) {
            $attempt->lockForUpdate();

            $existing = \App\Models\StudentAnswer::where('attempt_id', $attempt->id)
                ->where('question_id', $questionId)
                ->lockForUpdate()
                ->first();

            $now = now();
            if ($existing) {
                $existing->forceFill([
                    'selected_option_id' => $optionId,
                    'answer_text' => $answerText,
                    'answered_at' => $now,
                ])->saveQuietly();
            } else {
                \App\Models\StudentAnswer::create([
                    'attempt_id' => $attempt->id,
                    'question_id' => $questionId,
                    'selected_option_id' => $optionId,
                    'answer_text' => $answerText,
                    'answered_at' => $now,
                ]);
            }

            $attempt->forceFill(['last_activity_at' => $now])->saveQuietly();

            return [200, ['saved' => true, 'question_id' => $questionId], null];
        });
    }

    /**
     * Final submission. Transactional, idempotent, graded by the existing
     * ExamSubmissionService. The client cannot influence scoring.
     */
    public static function submit(ExamAttempt $attempt, $user, bool $auto = false): array
    {
        if ((int) $attempt->user_id !== (int) $user->id) {
            return [403, null, 'Unauthorized'];
        }

        if (in_array($attempt->attempt_status, ['submitted', 'completed', 'graded'], true)) {
            return [200, self::submissionSnapshot($attempt), null];
        }

        return DB::transaction(function () use ($attempt, $user, $auto) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if (in_array($locked->attempt_status, ['submitted', 'completed', 'graded'], true)) {
                return [200, self::submissionSnapshot($locked), null];
            }

            $expired = $locked->hasTimeExpired();
            if (! $expired && $auto) {
                // A stray auto flag from the client must not finalize early.
                $auto = false;
            }

            self::gradeAndClose($locked, $auto, $expired);

            self::logEvent($locked, $user, RealExamEventTypes::EXAM_SUBMITTED, [
                'auto' => $auto,
            ]);

            $settings = new RealExamSettings($locked->exam);
            $snap = self::submissionSnapshot($locked);
            $snap['result_visibility'] = $settings->resultVisibility();

            return [200, $snap, null];
        });
    }

    /** Snapshot of a finalized attempt (idempotent submit response). */
    private static function submissionSnapshot(ExamAttempt $attempt): array
    {
        return [
            'already_submitted' => true,
            'attempt_id' => $attempt->id,
            'score' => $attempt->score !== null ? (float) $attempt->score : null,
            'passed' => $attempt->getEffectivePassed(),
            'pass_mark' => $attempt->getEffectivePassMark(),
            'submitted_at' => optional($attempt->completed_at)->toIso8601String(),
            'auto_submitted' => (bool) $attempt->auto_submitted_at,
        ];
    }

    /** Finalize an attempt whose expires_at has passed (idempotent). */
    public static function finalizeExpired(ExamAttempt $attempt): void
    {
        if (! in_array($attempt->attempt_status, ['active'], true)) {
            return;
        }

        DB::transaction(function () use ($attempt) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if (! $locked || ! in_array($locked->attempt_status, ['active'], true)) {
                return;
            }

            self::gradeAndClose($locked, true, true);

            self::logEvent($locked, $locked->user, RealExamEventTypes::TIME_EXPIRED, []);
            self::logEvent($locked, $locked->user, RealExamEventTypes::AUTO_SUBMITTED, []);
        });
    }

    /** Shared finalization: grade via ExamSubmissionService, close the attempt. */
    private static function gradeAndClose(ExamAttempt $locked, bool $auto, bool $expired): void
    {
        $service = new ExamSubmissionService();
        $answers = \App\Models\StudentAnswer::where('attempt_id', $locked->id)->get()->toArray();
        $service->processSubmission($locked, $answers);

        $locked->refresh();
        $locked->forceFill([
            'attempt_status' => 'submitted',
            'status' => 'completed',
            'end_time' => now(),
            'completed_at' => now(),
            'auto_submitted_at' => $auto ? now() : $locked->auto_submitted_at,
            'time_expired' => $expired ? true : $locked->time_expired,
            'last_activity_at' => now(),
        ])->save();
    }

    /** Auto-submit for violation thresholds (records AUTO_SUBMITTED). */
    private static function autoSubmit(ExamAttempt $attempt, string $reason): void
    {
        DB::transaction(function () use ($attempt, $reason) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if (! $locked || ! in_array($locked->attempt_status, ['active'], true)) {
                return;
            }

            self::gradeAndClose($locked, true, false);

            self::logEvent($locked, $locked->user, RealExamEventTypes::AUTO_SUBMITTED, ['reason' => $reason]);
        });
    }

    /** Audit-trail writer (never throws - observability must not break exams). */
    private static function logEvent(
        ExamAttempt $attempt,
        $user,
        string $type,
        array $metadata = [],
        ?string $severity = null,
        int $weight = 0
    ): void {
        try {
            [$defaultSeverity,] = RealExamEventTypes::meta($type);
            \App\Models\ExamAttemptEvent::create([
                'attempt_id' => $attempt->id,
                'exam_id' => $attempt->exam_id,
                'user_id' => $user?->id ?? $attempt->user_id,
                'event_type' => $type,
                'severity' => $severity ?? $defaultSeverity,
                'violation_weight' => $weight,
                'metadata' => $metadata ?: null,
                'ip_address' => request()?->ip(),
                'user_agent' => substr((string) request()?->userAgent(), 0, 500),
                'occurred_at' => now(),
            ]);
        } catch (\Throwable $e) {
            \Log::warning('real_exam_event_log_failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * Record a reported anti-cheating event: validates the type, applies the
     * configured violation weight, and auto-submits when the threshold is hit.
     *
     * @return array{0:\App\Models\ExamAttemptEvent|null,1:int,2:?string} [event, newScore, error]
     */
    public static function recordEvent(ExamAttempt $attempt, $user, string $type, array $metadata = [], string $source = 'client'): array
    {
        if (! RealExamEventTypes::isValid($type)) {
            return [null, (int) $attempt->violation_score, 'Unknown event type.'];
        }

        $settings = new RealExamSettings($attempt->exam);
        [$severity, $defaultWeight] = RealExamEventTypes::meta($type);
        $weight = $settings->weightFor($type, $defaultWeight);

        $score = (int) $attempt->violation_score;
        $event = null;

        DB::transaction(function () use ($attempt, $user, $type, $severity, $weight, $metadata, $source, $settings, &$score, &$event) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if (! $locked || $locked->attempt_status !== 'active') {
                return;
            }

            $prevScore = (int) $locked->violation_score;
            $score = $prevScore + $weight;
            $locked->forceFill(['violation_score' => $score, 'last_activity_at' => now()])->save();

            $meta = array_merge(['source' => $source], $metadata);
            $event = self::writeEvent($locked, $user, $type, $severity, $weight, $meta);

            // Warn escalation: fires once, when the score first reaches the
            // warn threshold (crossing guard, so weight jumps cannot skip it).
            $warnAt = $settings->escalationWarnAt();
            if ($weight > 0 && $prevScore < $warnAt && $score >= $warnAt) {
                self::writeEvent($locked, $user, RealExamEventTypes::ESCALATION_WARNED, RealExamEventTypes::SEVERITY_MEDIUM, 0, ['score' => $score]);
            }

            // Lock escalation: only when auto-submit is disabled (otherwise the
            // violation threshold auto-submits instead of locking).
            $lockAt = $settings->escalationLockAt();
            if (
                ! $settings->autoSubmitOnThreshold()
                && $weight > 0
                && $prevScore < $lockAt
                && $score >= $lockAt
            ) {
                self::writeEvent($locked, $user, RealExamEventTypes::ESCALATION_LOCKED, RealExamEventTypes::SEVERITY_HIGH, 0, ['score' => $score]);
                $locked->forceFill(['attempt_status' => 'locked'])->save();
            }

            if (
                $settings->autoSubmitOnThreshold()
                && $weight > 0
                && $score >= $settings->violationThreshold()
            ) {
                self::writeEvent($locked, $user, RealExamEventTypes::VIOLATION_THRESHOLD_REACHED, RealExamEventTypes::SEVERITY_CRITICAL, 0, ['score' => $score]);
                self::gradeAndClose($locked, true, false);
                self::writeEvent($locked, $user, RealExamEventTypes::AUTO_SUBMITTED, RealExamEventTypes::SEVERITY_INFO, 0, ['reason' => 'violation_threshold']);
            }
        });

        return [$event, $score, null];
    }

    /**
     * Escalation re-auth: verifies the student's own account password and
     * unlocks a locked attempt. The timer keeps running (expires_at is never
     * touched); every attempt, successful or not, is logged.
     *
     * @return array{0:int,1:array<string,mixed>|null,2:?string}
     */
    public static function reauthorize(ExamAttempt $attempt, $user, string $password): array
    {
        if ((int) $attempt->user_id !== (int) $user->id) {
            return [404, null, 'Attempt not found.'];
        }

        if ($attempt->attempt_status !== 'locked') {
            return [422, null, 'This attempt is not locked.'];
        }

        if (! \Hash::check($password, $user->password)) {
            self::writeEvent($attempt, $user, RealExamEventTypes::ESCALATION_LOCKED, RealExamEventTypes::SEVERITY_HIGH, 0, ['reauth' => 'failed']);

            return [422, null, 'Incorrect password.'];
        }

        DB::transaction(function () use ($attempt, $user) {
            $locked = ExamAttempt::whereKey($attempt->id)->lockForUpdate()->first();

            if (! $locked || $locked->attempt_status !== 'locked') {
                return;
            }

            $locked->forceFill(['attempt_status' => 'active', 'last_activity_at' => now()])->save();
            self::writeEvent($locked, $user, RealExamEventTypes::ESCALATION_REAUTHORIZED, RealExamEventTypes::SEVERITY_INFO, 0, ['reauth' => 'success']);
        });

        return [200, self::attemptSnapshot($attempt->fresh()), null];
    }
    /** Whether an active attempt has passed its expires_at. */
    public static function isExpired(ExamAttempt $attempt): bool
    {
        return $attempt->attempt_status === 'active' && $attempt->hasTimeExpired();
    }

    /**
     * Full client-facing attempt state. server_time + remaining_seconds are
     * authoritative — the frontend timer only renders them.
     */
    public static function attemptSnapshot(ExamAttempt $attempt): array
    {
        $settings = new RealExamSettings($attempt->exam);
        $active = $attempt->attempt_status === 'active';

        return [
            'attempt_id' => $attempt->id,
            'exam_id' => $attempt->exam_id,
            'attempt_number' => $attempt->attempt_number,
            'status' => $attempt->attempt_status,
            'started_at' => optional($attempt->start_time)->toIso8601String(),
            'expires_at' => optional($attempt->expires_at)->toIso8601String(),
            'server_time' => now()->toIso8601String(),
            'remaining_seconds' => $active ? $attempt->getRemainingTime() : 0,
            'total_questions' => (int) $attempt->total_questions,
            'answered_count' => \App\Models\StudentAnswer::where('attempt_id', $attempt->id)->whereNotNull('selected_option_id')->orWhere(function ($q) use ($attempt) { $q->where('attempt_id', $attempt->id)->whereNotNull('answer_text'); })->count(),
            'question_order' => $attempt->question_order ?: [],
            'violation_score' => (int) $attempt->violation_score,
            'violation_threshold' => $settings->violationThreshold(),
            'auto_submitted_at' => optional($attempt->auto_submitted_at)->toIso8601String(),
            'score' => $attempt->score !== null ? (float) $attempt->score : null,
            'passed' => $active ? null : $attempt->getEffectivePassed(),
            'settings' => $settings->toPublicArray(),
        ];
    }

    /** Direct event-row writer used by recordEvent (logEvent wraps this). */
    private static function writeEvent(
        ExamAttempt $attempt,
        $user,
        string $type,
        string $severity,
        int $weight,
        array $metadata = []
    ): \App\Models\ExamAttemptEvent {
        return \App\Models\ExamAttemptEvent::create([
            'attempt_id' => $attempt->id,
            'exam_id' => $attempt->exam_id,
            'user_id' => $user?->id ?? $attempt->user_id,
            'event_type' => $type,
            'severity' => $severity,
            'violation_weight' => $weight,
            'metadata' => $metadata ?: null,
            'ip_address' => request()?->ip(),
            'user_agent' => substr((string) request()?->userAgent(), 0, 500),
            'occurred_at' => now(),
        ]);
    }

}
