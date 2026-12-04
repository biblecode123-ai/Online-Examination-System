<?php

namespace App\Support;

use App\Models\Exam;
use App\Models\ExamStudent;
use App\Models\User;
use App\Services\RealExam\RealExamPasswordService;
use Illuminate\Support\Facades\DB;

/**
 * Exam lifecycle for the teacher-controlled Real Exam workflow.
 *
 *   draft → ready → started → completed     (ready → draft allowed pre-start)
 *
 * A NULL exams.lifecycle_status means the exam is NOT teacher-governed
 * (legacy Study/Test/Gaming exams, admin/seed data); those are untouched by
 * every check in this class.
 */
final class ExamLifecycle
{
    public const DRAFT = 'draft';
    public const READY = 'ready';
    public const STARTED = 'started';
    public const COMPLETED = 'completed';

    public const ALL = [self::DRAFT, self::READY, self::STARTED, self::COMPLETED];

    /** Allowed forward transitions (reverse handled explicitly for revert). */
    private const TRANSITIONS = [
        self::DRAFT => [self::READY],
        self::READY => [self::STARTED, self::DRAFT],
        self::STARTED => [self::COMPLETED],
        self::COMPLETED => [],
    ];

    public static function isValid(?string $status): bool
    {
        return $status !== null && in_array($status, self::ALL, true);
    }

    /** Whether this exam is governed by the teacher lifecycle at all. */
    public static function isGoverned(Exam $exam): bool
    {
        return $exam->lifecycle_status !== null;
    }

    public static function canTransition(?string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Preconditions that must hold before an exam may become Ready.
     *
     * @return string[] Human-readable blockers; empty = ready to go.
     */
    public static function readyBlockers(Exam $exam): array
    {
        $blockers = [];

        if ((int) DB::table('exam_questions')->where('exam_id', $exam->id)->count() < 1) {
            $blockers[] = 'The exam needs at least one question before it can be marked Ready.';
        }

        if ((int) ($exam->total_time ?? 0) < 1) {
            $blockers[] = 'The exam needs a valid duration before it can be marked Ready.';
        }

        if (! RealExamPasswordService::requiresPassword($exam)) {
            $blockers[] = 'An exam access password must be set before the exam can be marked Ready.';
        }

        if (! $exam->department_id) {
            $blockers[] = 'The exam must be restricted to a department before it can be marked Ready.';
        }

        $assigned = ExamStudent::where('exam_id', $exam->id)->where('is_active', true)->exists()
            || $exam->audienceAssignments()->exists();

        if (! $assigned) {
            $blockers[] = 'At least one student must be assigned before the exam can be marked Ready.';
        }

        return $blockers;
    }

    /**
     * Whether the given student is explicitly assigned to a teacher-governed
     * exam (exam_students roster, mirrored audience assignments, or staff).
     */
    public static function isStudentAssigned(Exam $exam, User $user): bool
    {
        if (method_exists($user, 'hasAnyRole') && $user->hasAnyRole(['admin', 'encoder'])) {
            return true;
        }

        $rostered = ExamStudent::where('exam_id', $exam->id)
            ->where('student_id', $user->id)
            ->where('is_active', true)
            ->exists();

        return $rostered
            || $exam->audienceAssignments()->where('user_id', $user->id)->exists();
    }
}
