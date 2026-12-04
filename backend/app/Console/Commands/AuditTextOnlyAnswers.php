<?php

namespace App\Console\Commands;

use App\Models\ExamAttempt;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\StudentAnswer;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Audit for attempts graded before the option-resolution fix.
 *
 * PATHOLOGY (see ExamSubmissionService::storeAnswer): before the fix, the
 * study-mode completion payload identified the chosen option by its TEXT only
 * (answer_text), so student_answers rows were stored with selected_option_id
 * = NULL. StudentAnswer::evaluate() grades MCQ/true_false strictly from
 * selected_option_id, so a text answer that WAS the correct option recorded
 * as wrong — deflating the attempt's score, correct_answers, points and any
 * pass/fail decision derived from them.
 *
 * This command finds those rows, determines how many would flip to correct
 * once the text is resolved against the question's options (the same strict
 * id/text/label matching the fix performs), and recomputes what each
 * affected attempt's score WOULD be. It is read-only: nothing is modified.
 *
 * Usage:
 *   php artisan attempts:audit-text-only
 *   php artisan attempts:audit-text-only --exam=10103 --mode=study
 *   php artisan attempts:audit-text-only --json        (machine-readable)
 */
class AuditTextOnlyAnswers extends Command
{
    protected $signature = 'attempts:audit-text-only
                            {--exam= : Restrict the audit to one exam id}
                            {--user= : Restrict the audit to one user id}
                            {--mode= : Restrict to a mode (e.g. study)}
                            {--json : Emit JSON instead of a table}';

    protected $description = 'Find completed attempts graded before the option-resolution fix (text-only answers stored without selected_option_id)';

    public function handle(): int
    {
        $attemptQuery = ExamAttempt::query()
            ->where('status', 'completed')
            ->with(['exam:id,exam_title']);

        if ($examId = $this->option('exam')) {
            $attemptQuery->where('exam_id', (int) $examId);
        }
        if ($userId = $this->option('user')) {
            $attemptQuery->where('user_id', (int) $userId);
        }
        if ($mode = $this->option('mode')) {
            $attemptQuery->where('mode', $mode);
        }

        $attemptIds = $attemptQuery->pluck('id');
        $totalAttempts = $attemptIds->count();

        if ($totalAttempts === 0) {
            $this->info('No completed attempts matched the given filters.');

            return self::SUCCESS;
        }

        // Latest answer row per (attempt, question) — grading counts only the
        // student's final choice, never superseded rows.
        $latestIds = StudentAnswer::query()
            ->selectRaw('MAX(id) as id')
            ->whereIn('attempt_id', $attemptIds)
            ->groupBy('attempt_id', 'question_id')
            ->pluck('id');

        $answers = StudentAnswer::query()
            ->whereIn('id', $latestIds)
            ->whereIn('attempt_id', $attemptIds)
            ->get();

        // Only choice questions suffer the pathology; blank/matching/essay are
        // graded from answer_text by design.
        $answerRows = $answers->filter(function (StudentAnswer $a) {
            $type = $a->question?->question_type;

            return $type === 'multiple_choice' || $type === 'mcq' || $type === 'true_false';
        });

        $orphans = $answerRows->filter(
            fn (StudentAnswer $a) => $a->selected_option_id === null
                && (($a->answer_text !== null && $a->answer_text !== '')
                    || ($a->selected_option !== null && $a->selected_option !== ''))
        );

        $this->line("Completed attempts scanned: {$totalAttempts}");
        $this->line('Choice answers graded (latest per question): ' . $answerRows->count());
        $this->line('Text-only rows missing selected_option_id: ' . $orphans->count());

        $byAttempt = $orphans->groupBy('attempt_id');
        if ($byAttempt->isEmpty()) {
            $this->info('No affected attempts — every graded choice answer carries a resolved option id.');

            return self::SUCCESS;
        }

        $affected = [];
        foreach ($byAttempt as $attemptId => $rows) {
            /** @var ExamAttempt|null $attempt */
            $attempt = ExamAttempt::with('exam')->find($attemptId);
            if (! $attempt) {
                continue;
            }

            $flips = 0;       // would flip wrong -> correct (score-impacting)
            $resolvedWrong = 0; // resolves to a real, but genuinely wrong, option (cosmetic only)
            $unresolved = 0;  // text matches no current option (content may have changed)

            foreach ($rows as $row) {
                $resolved = $this->resolveOption($row->question, $row->answer_text ?? $row->selected_option);
                if ($resolved === null) {
                    $unresolved++;
                } elseif ((bool) $resolved->is_correct) {
                    $flips++;
                } else {
                    $resolvedWrong++;
                }
            }

            if ($flips === 0) {
                // No score impact: keep the report focused on misgraded attempts.
                continue;
            }

            $recomputed = $this->recompute($attempt);

            $affected[] = [
                'attempt_id' => (int) $attemptId,
                'user_id' => (int) $attempt->user_id,
                'exam_id' => (int) $attempt->exam_id,
                'exam' => $attempt->exam?->exam_title,
                'mode' => $attempt->mode,
                'completed_at' => optional($attempt->completed_at ?? $attempt->end_time ?? $attempt->created_at)->toDateTimeString(),
                'text_only_rows' => $rows->count(),
                'would_flip_correct' => $flips,
                'resolved_wrong' => $resolvedWrong,
                'unresolved' => $unresolved,
                'old_score' => (float) $attempt->score,
                'new_score' => $recomputed['score'],
                'old_correct' => (int) $attempt->correct_answers,
                'new_correct' => $recomputed['correct'],
                'old_wrong' => (int) $attempt->wrong_answers,
                'new_wrong' => $recomputed['wrong'],
                'old_skipped' => (int) $attempt->skipped_answers,
                'new_skipped' => $recomputed['skipped'],
            ];
        }

        if (empty($affected)) {
            $this->info('Orphan rows exist, but none would flip to correct — no score impact.');

            return self::SUCCESS;
        }

        usort($affected, fn ($a, $b) => $b['would_flip_correct'] <=> $a['would_flip_correct']);

        if ($this->option('json')) {
            $this->line(json_encode(['affected_attempts' => $affected], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }

        $this->warn('Affected attempts (re-grading with the fix would change the recorded result):');
        $this->table(
            ['attempt', 'user', 'exam', 'mode', 'completed', 'flips', 'score old→new', 'correct old→new'],
            array_map(fn ($r) => [
                $r['attempt_id'],
                $r['user_id'],
                "#{$r['exam_id']} " . \Illuminate\Support\Str::limit((string) $r['exam'], 28),
                $r['mode'],
                $r['completed_at'],
                $r['would_flip_correct'],
                "{$r['old_score']} → {$r['new_score']}",
                "{$r['old_correct']} → {$r['new_correct']}",
            ], $affected)
        );

        $totalFlips = array_sum(array_column($affected, 'would_flip_correct'));
        $this->line(sprintf(
            'Summary: %d attempt(s) misgraded, %d answer(s) would flip to correct.',
            count($affected),
            $totalFlips
        ));

        return self::SUCCESS;
    }

    /**
     * Resolve a raw text/label/id choice against a question's options using
     * the same strict matching as ExamSubmissionService::storeAnswer.
     */
    private function resolveOption(?Question $question, ?string $raw): ?object
    {
        if (! $question || $raw === null || $raw === '') {
            return null;
        }

        return $question->options->first(function ($option) use ($raw) {
            return (string) $option->id === (string) $raw
                || (string) $option->option_text === (string) $raw
                || (string) ($option->option_label ?? '') === (string) $raw;
        });
    }

    /**
     * Recompute the attempt's counters/score as the fixed pipeline would
     * (mirrors ExamSubmissionService::updateAttemptScore).
     *
     * @return array{score: float, correct: int, wrong: int, skipped: int}
     */
    private function recompute(ExamAttempt $attempt): array
    {
        $examQuestionRows = ExamQuestion::query()
            ->where('exam_id', $attempt->exam_id)
            ->get(['question_id', 'points'])
            ->keyBy('question_id');

        $latestIds = StudentAnswer::query()
            ->selectRaw('MAX(id) as id')
            ->where('attempt_id', $attempt->id)
            ->groupBy('question_id')
            ->pluck('id');

        $answers = StudentAnswer::query()
            ->whereIn('id', $latestIds)
            ->where('attempt_id', $attempt->id)
            ->get()
            ->keyBy('question_id');

        $correct = 0;
        $wrong = 0;
        $score = 0.0;

        foreach ($examQuestionRows as $questionId => $pivot) {
            $answer = $answers->get($questionId);

            if (! $answer || $answer->selected_option_id === null
                && ($answer->answer_text === null || $answer->answer_text === '')) {
                continue; // skipped
            }

            $isCorrect = $this->regrade($answer);

            if ($isCorrect === null) {
                continue; // non-choice type, leave as-is
            }

            if ($isCorrect) {
                $correct++;
                $score += (float) ($pivot->points ?? 1);
            } else {
                $wrong++;
            }
        }

        $totalQuestions = $examQuestionRows->count();
        $skipped = max(0, $totalQuestions - ($correct + $wrong));
        $maxPoints = (float) $examQuestionRows->sum(fn ($q) => $q->points ?? 1);
        $percentage = $maxPoints > 0 ? round(($score / $maxPoints) * 100, 2) : 0.0;

        return [
            'score' => $percentage,
            'correct' => $correct,
            'wrong' => $wrong,
            'skipped' => $skipped,
        ];
    }

    /**
     * Re-grade one answer under the fixed semantics (choice questions by
     * resolved option id, with the same text fallback as the fix).
     */
    private function regrade(StudentAnswer $answer): ?bool
    {
        $question = $answer->question;
        $type = $question?->question_type;

        if (! in_array($type, ['multiple_choice', 'mcq', 'true_false'], true)) {
            return null;
        }

        $optionId = $answer->selected_option_id;

        if (! $optionId) {
            $resolved = $this->resolveOption($question, $answer->answer_text ?? $answer->selected_option);
            $optionId = $resolved?->id;
        }

        if (! $optionId) {
            return false;
        }

        return $question->options->contains(
            fn ($option) => (int) $option->id === (int) $optionId && (bool) $option->is_correct
        );
    }
}
