<?php

namespace App\Services;

use App\Models\Question;
use App\Models\User;

/**
 * Department Premium eligibility rule.
 *
 * Premium may only be sold (and premium-gated content only used) in a
 * department whose pool of AVAILABLE questions has reached the configured
 * threshold (config: services.premium.min_questions, default 400).
 *
 * An "available" question is one students can actually use:
 *   - published            → questions.approved = true (draft/unapproved
 *                            questions never count)
 *   - not deleted          → questions.deleted_at IS NULL (soft deletes)
 *   - assigned to the dept → reachable through the curriculum chain
 *                            (question → topic → chapter → course →
 *                            course_department pivot) OR through one of the
 *                            department's non-deleted exams
 *                            (exam_questions → exams; the Exam model's
 *                            soft-delete scope applies automatically).
 *
 * Nothing here ever moves free questions behind the Premium wall — the rule
 * only gates subscriptions and premium entitlements. Department names and
 * question counts are NEVER hardcoded: the count is computed from the
 * database and the threshold comes from configuration.
 */
class PremiumEligibilityService
{
    /** Fallback threshold — used only when config is missing. */
    public const DEFAULT_MIN_QUESTIONS = 400;

    /** Backend error_code for every rejection caused by this rule. */
    public const ERROR_CODE = 'PREMIUM_NOT_AVAILABLE';

    /** Configured threshold (never hardcoded anywhere else). */
    public static function minQuestions(): int
    {
        return max(0, (int) config('services.premium.min_questions', self::DEFAULT_MIN_QUESTIONS));
    }

    /** The exact student-facing message; threshold interpolated dynamically. */
    public static function unavailableMessage(?int $minQuestions = null): string
    {
        $min = $minQuestions ?? self::minQuestions();

        return "Premium is not available yet for this department. We are adding more questions and study materials. Premium will become available when this department reaches {$min} questions.";
    }

    /**
     * Distinct available questions for one department — always DB-computed.
     */
    public static function availableQuestionCount(int $departmentId): int
    {
        return Question::query()
            ->where('questions.approved', true)
            ->whereNull('questions.deleted_at')
            ->where(function ($query) use ($departmentId) {
                $query
                    ->whereHas(
                        'topic.chapter.course.departments',
                        fn ($dept) => $dept->where('departments.id', $departmentId)
                    )
                    ->orWhereHas(
                        'exams',
                        fn ($exam) => $exam->where('exams.department_id', $departmentId)
                    );
            })
            ->count();
    }

    /**
     * Available question counts for MANY departments in one query — the
     * per-department loop above (N queries) stays the single-department
     * authority, while list surfaces (dept dropdowns, selectors) use this to
     * decorate every row without a count query per department.
     *
     * Returns [department_id => available_count] for departments that HAVE
     * available questions (absent key = 0).
     */
    public static function availableCountsByDepartment(): array
    {
        // One grouped query per assignment channel (same two channels the
        // per-department count uses via its OR), merged in PHP. Two cheap
        // grouped scans beat N per-department OR-counts on list surfaces.
        $curriculum = Question::query()
            ->selectRaw('count(distinct questions.id) as available_questions')
            ->addSelect('course_department.department_id')
            ->join('topics', 'topics.id', '=', 'questions.topic_id')
            ->join('chapters', 'chapters.id', '=', 'topics.chapter_id')
            ->join('courses', 'courses.id', '=', 'chapters.course_id')
            ->join('course_department', 'course_department.course_id', '=', 'courses.id')
            ->where('questions.approved', true)
            ->whereNull('questions.deleted_at')
            ->whereNull('courses.deleted_at')
            ->groupBy('course_department.department_id')
            ->get();

        $examBased = Question::query()
            ->selectRaw('count(distinct questions.id) as available_questions')
            ->addSelect('exams.department_id')
            ->join('exam_questions', 'exam_questions.question_id', '=', 'questions.id')
            ->join('exams', 'exams.id', '=', 'exam_questions.exam_id')
            ->where('questions.approved', true)
            ->whereNull('questions.deleted_at')
            ->whereNull('exams.deleted_at')
            ->whereNotNull('exams.department_id')
            ->groupBy('exams.department_id')
            ->get();

        // A question assigned through BOTH channels belongs to the union —
        // per-department MAX is correct because both channels count the same
        // question pool (max >= either single-channel count; never a sum).
        $counts = [];
        foreach ($curriculum as $row) {
            $counts[(int) $row->department_id] = (int) $row->available_questions;
        }
        foreach ($examBased as $row) {
            $deptId = (int) $row->department_id;
            $counts[$deptId] = max($counts[$deptId] ?? 0, (int) $row->available_questions);
        }

        return $counts;
    }

    /** Whether the department has reached the configured threshold. */
    public static function isEligible(?int $departmentId): bool
    {
        if (! $departmentId) {
            return false;
        }

        return self::availableQuestionCount($departmentId) >= self::minQuestions();
    }

    /** Full eligibility payload for API responses. */
    public static function payload(?int $departmentId): array
    {
        $minQuestions = self::minQuestions();
        $available = $departmentId ? self::availableQuestionCount($departmentId) : 0;
        $eligible = (bool) $departmentId && $available >= $minQuestions;

        return [
            'department_id' => $departmentId,
            'available_questions' => $available,
            'min_questions' => $minQuestions,
            'eligible' => $eligible,
            'message' => $eligible ? null : self::unavailableMessage($minQuestions),
        ];
    }

    /**
     * Rejection body when a purchase / access request must be refused, or
     * null when the user may proceed. Users without a department return null
     * — the DEPARTMENT_REQUIRED rule owns that case and shows its own
     * message.
     */
    public static function denial(?User $user): ?array
    {
        if (! $user || ! $user->department_id) {
            return null;
        }

        $payload = self::payload((int) $user->department_id);

        if ($payload['eligible']) {
            return null;
        }

        return [
            'success' => false,
            'message' => $payload['message'],
            'error_code' => self::ERROR_CODE,
            'available_questions' => $payload['available_questions'],
            'min_questions' => $payload['min_questions'],
        ];
    }

    /**
     * Whether premium entitlements (premium-audience content, premium exam
     * features) may be used by this user right now:
     *   - staff and Tutorial students are unaffected (Tutorial is a separate
     *     package with its own purchase flow),
     *   - users without a department keep their current behaviour (the
     *     department rule handles them separately),
     *   - otherwise the user's own department must be eligible.
     */
    public static function premiumEntitlementAvailable(?User $user): bool
    {
        if (! $user) {
            return false;
        }

        if (EntitlementService::isStaff($user) || $user->isTutorial()) {
            return true;
        }

        if (! $user->department_id) {
            return true;
        }

        return self::isEligible((int) $user->department_id);
    }
}
