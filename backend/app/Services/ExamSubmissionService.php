<?php

namespace App\Services;

use App\Models\ExamAttempt;
use App\Models\OptionStatistic;
use App\Models\Question;
use App\Models\StudentAnswer;
use App\Events\ExamSubmitted;
use Illuminate\Support\Facades\DB;

class ExamSubmissionService
{
    /**
     * Process exam submission with all answers and update analytics.
     *
     * @return array
     */
    public function processSubmission(ExamAttempt $attempt, array $answers)
    {
        $result = DB::transaction(function () use ($attempt, $answers) {
            // Get all questions for this exam via the pivot table
            $examQuestionIds = DB::table('exam_questions')
                ->where('exam_id', $attempt->exam_id)
                ->pluck('question_id')
                ->toArray();

            // ACCESS: a capped attempt (non-Premium student on a Premium exam
            // in an eligible department) only covers the questions the student
            // was allowed to see. Grading counts exactly that subset — the
            // questions past the lock were never served, so they must not be
            // counted as skipped either.
            $attemptAllowedIds = $attempt->access_question_ids;
            if (! empty($attemptAllowedIds) && is_array($attemptAllowedIds)) {
                $allowed = array_flip(array_map('intval', $attemptAllowedIds));
                $examQuestionIds = array_values(array_filter(
                    $examQuestionIds,
                    fn ($questionId) => isset($allowed[(int) $questionId])
                ));
            }

            $totalQuestions = count($examQuestionIds);
            $correctAnswers = 0;
            $wrongAnswers = 0;
            $skippedAnswers = 0;
            $totalScore = 0;

            // Create a map of questions in this attempt for validation
            $validQuestionIds = array_flip($examQuestionIds);

            // Process each answer
            foreach ($answers as $answerData) {
                $questionId = $answerData['question_id'] ?? null;

                // Skip if question is not part of this exam
                if (! $questionId || ! isset($validQuestionIds[$questionId])) {
                    continue;
                }

                // Check if student skipped this question
                $isSkipped = ! isset($answerData['selected_option_id']) && ! isset($answerData['answer_text']);

                // Store the answer
                $studentAnswer = $this->storeAnswer($attempt->id, $questionId, $answerData);

                if ($studentAnswer) {
                    // Evaluate the answer
                    $isCorrect = $studentAnswer->evaluate();
                    $studentAnswer->is_correct = $isCorrect;
                    $studentAnswer->points = $studentAnswer->calculatePoints();
                    $studentAnswer->save();

                    // Update option statistics for MCQ questions
                    if ($studentAnswer->selected_option_id && ! $isSkipped) {
                        $this->updateOptionStatistics($questionId, $studentAnswer->selected_option_id);
                    }

                    // NOTE: per-question QuestionStat + StudentQuestionAnalytics
                    // updates happen exactly once, in the ExamSubmitted listener
                    // (UpdateQuestionStatistics -> QuestionStatisticsService).
                    // This method used to also call updateQuestionStatistics()
                    // here, double-counting every answer in question_stats.

                    if ($isSkipped) {
                        $skippedAnswers++;
                    } elseif ($isCorrect) {
                        $correctAnswers++;
                        $totalScore += $studentAnswer->points;
                    } else {
                        $wrongAnswers++;
                    }
                }
            }

            // Count questions that weren't answered as skipped. Their
            // question_stats entries are recorded by the listener, which
            // derives the same unanswered set (see QuestionStatisticsService).
            $answeredQuestionIds = array_column($answers, 'question_id');
            foreach ($examQuestionIds as $qId) {
                if (! in_array($qId, $answeredQuestionIds)) {
                    $skippedAnswers++;
                }
            }

            // Update the exam attempt with final score
            $this->updateAttemptScore($attempt, $totalScore, $correctAnswers, $wrongAnswers, $skippedAnswers, $totalQuestions);

            return [
                'score' => $totalScore,
                'correct_answers' => $correctAnswers,
                'wrong_answers' => $wrongAnswers,
                'skipped_answers' => $skippedAnswers,
                'total_questions' => $totalQuestions,
            ];
        });

        // Dispatch event after transaction commits (for statistics engine)
        ExamSubmitted::dispatch($attempt->fresh(), $answers);

        return [
            'score' => $attempt->fresh()->score,
            'correct_answers' => $attempt->fresh()->correct_answers,
            'wrong_answers' => $attempt->fresh()->wrong_answers,
            'skipped_answers' => $attempt->fresh()->skipped_answers,
            'total_questions' => $attempt->fresh()->total_questions,
        ];
    }

    /**
     * Store a student answer.
     *
     * @param  int  $attemptId
     * @param  int  $questionId
     * @param  array  $answerData
     * @return StudentAnswer|null
     */
    private function storeAnswer($attemptId, $questionId, $answerData)
    {
        // Check if there's an existing answer for this question (answer change tracking)
        $existingAnswer = StudentAnswer::where('attempt_id', $attemptId)
            ->where('question_id', $questionId)
            ->first();

        $changeCount = 0;
        $initialOptionId = null;
        $firstAnsweredAt = now();

        if ($existingAnswer) {
            // Student is changing their answer
            $changeCount = ($existingAnswer->answer_change_count ?? 0) + 1;
            $initialOptionId = $existingAnswer->initial_selected_option_id ?? $existingAnswer->selected_option_id;
            $firstAnsweredAt = $existingAnswer->first_answered_at ?? $existingAnswer->answered_at;
            
            // Delete the old answer and create a new one
            $existingAnswer->delete();
        }

        // Create question snapshot for historical accuracy
        $question = \App\Models\Question::with('options')->find($questionId);
        $questionSnapshot = null;

        // Some clients (notably the study-mode completion payload) identify the
        // chosen option by its text/label only. evaluate() scores multiple
        // choice and true/false answers from selected_option_id, so without
        // resolving it here the student's real choice is recorded as incorrect.
        $selectedOptionId = $answerData['selected_option_id'] ?? null;
        $selectedOption = $answerData['selected_option'] ?? null;
        $answerText = $answerData['answer_text'] ?? null;

        if (! $selectedOptionId && $question) {
            $rawChoice = $selectedOption ?? $answerText;
            if ($rawChoice !== null && $rawChoice !== '') {
                $matchedOption = $question->options->first(function ($option) use ($rawChoice) {
                    return (string) $option->id === (string) $rawChoice
                        || (string) $option->option_text === (string) $rawChoice
                        || (string) ($option->option_label ?? '') === (string) $rawChoice;
                });

                if ($matchedOption) {
                    $selectedOptionId = $matchedOption->id;
                    $selectedOption = $matchedOption->option_text;
                }
            }
        }

        if ($question) {
            $questionSnapshot = [
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'options' => $question->options->map(fn($opt) => [
                    'id' => $opt->id,
                    'text' => $opt->option_text,
                    'is_correct' => $opt->is_correct,
                ])->toArray(),
                'snapshot_at' => now()->toISOString(),
            ];
        }

        $answer = StudentAnswer::create([
            'attempt_id' => $attemptId,
            'question_id' => $questionId,
            'selected_option' => $selectedOption,
            'selected_option_id' => $selectedOptionId,
            'answer_text' => $answerText,
            'time_taken_seconds' => $answerData['time_taken_seconds'] ?? $answerData['time_spent'] ?? null,
            'confidence_level' => $answerData['confidence_level'] ?? null,
            'metadata' => $answerData['metadata'] ?? null,
            'initial_selected_option_id' => $initialOptionId,
            'answer_change_count' => $changeCount,
            'first_answered_at' => $firstAnsweredAt,
            'question_snapshot' => $questionSnapshot,
            'answered_at' => now(),
        ]);

        return $answer;
    }

    /**
     * Update option statistics when an option is selected.
     *
     * @param  int  $questionId
     * @param  int  $optionId
     * @return void
     */
    private function updateOptionStatistics($questionId, $optionId)
    {
        // (question_id, option_id) is UNIQUE, but the rows are soft deletable.
        // A trashed row still holds that key, so a plain firstOrNew() cannot
        // see it and the following insert fails with a duplicate-entry
        // integrity error (which surfaces as "A database error occurred" for
        // the whole submission). Revive the trashed row instead.
        $stat = OptionStatistic::withTrashed()->firstOrNew([
            'question_id' => $questionId,
            'option_id' => $optionId,
        ]);

        if ($stat->trashed()) {
            $stat->deleted_at = null;
        }

        $stat->selected_count = ($stat->selected_count ?? 0) + 1;
        $stat->save();
    }

    /**
     * Update the exam attempt with final score.
     *
     * @param  int  $score
     * @param  int  $correctAnswers
     * @param  int  $wrongAnswers
     * @param  int  $skippedAnswers
     * @param  int  $totalQuestions
     * @return void
     */
    private function updateAttemptScore(
        ExamAttempt $attempt,
        $score,
        $correctAnswers,
        $wrongAnswers,
        $skippedAnswers,
        $totalQuestions
    ) {
        // Get the exam questions with their actual points via the pivot table
        $examQuestionsData = DB::table('exam_questions')
            ->where('exam_id', $attempt->exam_id)
            ->get();

        // ACCESS: a capped attempt's maximum is the subset it covers (see
        // processSubmission) — never the whole exam.
        $attemptAllowedIds = $attempt->access_question_ids;
        if (! empty($attemptAllowedIds) && is_array($attemptAllowedIds)) {
            $allowed = array_flip(array_map('intval', $attemptAllowedIds));
            $examQuestionsData = $examQuestionsData->filter(
                fn ($q) => isset($allowed[(int) $q->question_id])
            )->values();
        }

        // Calculate maximum possible points based on each question's points value
        $maxPoints = $examQuestionsData->sum(function ($q) {
            return $q->points ?? 1;
        });

        // Calculate percentage score
        $percentageScore = $maxPoints > 0
            ? round(($score / $maxPoints) * 100, 2)
            : 0;

        $exam = $attempt->exam ?? \App\Models\Exam::find($attempt->exam_id);
        $passMark = (int) ($exam?->passing_percentage ?? 50);
        $passed = (float) $percentageScore >= (float) $passMark;

        $attempt->update([
            'score' => $percentageScore,
            'correct_answers' => $correctAnswers,
            'wrong_answers' => $wrongAnswers,
            'skipped_answers' => $skippedAnswers,
            'total_questions' => $totalQuestions,
            'pass_mark' => $passMark,
            'passed' => $passed,
            'end_time' => now(),
            // Trends / attempts-by-month / month-streak queries read
            // completed_at — without it every submitted attempt looked
            // "unfinished" to them even though status was completed.
            'completed_at' => $attempt->completed_at ?? now(),
            'status' => 'completed',
        ]);
    }

    /**
     * Get the difficulty classification based on difficulty index.
     *
     * @param  float  $difficultyIndex
     * @return string
     */
    public static function getDifficultyClassification($difficultyIndex)
    {
        if ($difficultyIndex >= 0.80) {
            return 'very easy';
        } elseif ($difficultyIndex >= 0.60) {
            return 'easy';
        } elseif ($difficultyIndex >= 0.40) {
            return 'medium';
        } elseif ($difficultyIndex >= 0.20) {
            return 'difficult';
        } else {
            return 'very difficult';
        }
    }
}
