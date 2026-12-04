<?php

namespace App\Support;

use App\Models\Exam;
use App\Models\ExamCategory;

/**
 * Category → attempt-mode business rules, enforced server-side.
 *
 * The exam_modes catalog (study / test / gaming / real_state) is the only
 * source of mode identity — never numeric IDs. Quiz categories accept ONLY
 * Gaming Mode (spec §3); Real Exam categories accept ONLY Real Exam Mode.
 * Everything else keeps the category's default set.
 *
 * Used by ExamController (store/update) so the CMS cannot persist an
 * invalid mode configuration regardless of what the frontend sends.
 */
class ExamCategoryRules
{
    /**
     * Mode names an exam of this category may be configured with.
     *
     * @return string[]
     */
    public static function allowedModeNames(ExamCategory $category): array
    {
        $slug = strtolower((string) $category->slug);

        if ($slug === ExamCategory::QUIZ_SLUG) {
            return ['gaming'];
        }

        if ($slug === 'real-exam' || $category->is_real_exam) {
            return ['real_state'];
        }

        return $category->getAllowedModes();
    }

    /**
     * Normalize + validate a client-supplied allowed_modes list against the
     * category rules. Returns the canonical mode names, or a validation
     * error message when a mode is forbidden for this category.
     *
     * @param  string[]|null  $modeNames
     * @return array{ok: bool, modes?: string[], message?: string}
     */
    public static function validateModes(ExamCategory $category, ?array $modeNames): array
    {
        if ($modeNames === null) {
            return ['ok' => true];
        }

        $allowed = self::allowedModeNames($category);
        $normalized = [];

        foreach ($modeNames as $mode) {
            $name = Exam::normalizeModeName((string) $mode);
            if ($name === null || $name === '') {
                continue;
            }
            if (! in_array($name, $allowed, true)) {
                return [
                    'ok' => false,
                    'message' => "Mode '{$name}' is not allowed for the '{$category->name}' category. Allowed modes: ".implode(', ', $allowed),
                ];
            }
            $normalized[] = $name;
        }

        return ['ok' => true, 'modes' => array_values(array_unique($normalized))];
    }

    /**
     * Whether changing an exam's category would invalidate existing attempt
     * history (spec §24: never silently destroy history). A conversion is
     * only safe while the exam has no attempts.
     */
    public static function conversionBlocked(Exam $exam, ExamCategory $newCategory): bool
    {
        if ($exam->category_id === $newCategory->id) {
            return false;
        }

        $fromQuiz = $exam->category && $exam->category->isQuizCategory();
        $toQuiz = $newCategory->isQuizCategory();

        // Any category change on an exam that already has attempts would
        // change the meaning of that history (mode set, attempt rules,
        // availability semantics). Block it with a clear message instead.
        if ($exam->examAttempts()->exists()) {
            return true;
        }

        // Even without attempts, a quiz → non-quiz (or reverse) conversion
        // flips gaming-only/one-attempt semantics — allowed only when clean.
        return $fromQuiz !== $toQuiz;
    }
}
