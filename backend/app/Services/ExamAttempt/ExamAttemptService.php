<?php

namespace App\Services\ExamAttempt;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Leaderboard;
use App\Models\OptionStatistic;
use App\Models\QuestionStat;
use App\Models\UserActivityLog;
use App\Services\ExamSubmissionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ExamAttemptService
{
    public function getPaginated(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return ExamAttempt::with(['user', 'exam', 'exam.category'])->paginate($perPage);
    }

    public function findById(int $id): ExamAttempt
    {
        return ExamAttempt::with(['user', 'exam', 'exam.category', 'studentAnswers'])->findOrFail($id);
    }

    public function create(array $data): ExamAttempt
    {
        return ExamAttempt::create($data);
    }

    public function update(ExamAttempt $attempt, array $data): ExamAttempt
    {
        $attempt->update($data);
        return $attempt;
    }

    public function delete(ExamAttempt $attempt): bool
    {
        return $attempt->delete();
    }

    public function getStudentAttempts(int $userId, int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return ExamAttempt::where('user_id', $userId)
            ->with(['exam', 'exam.category'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function getExamAttempts(int $examId, int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return ExamAttempt::where('exam_id', $examId)
            ->with(['user', 'exam.category'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    public function startExam(int $userId, int $examId, string $mode, ?string $source = null): array
    {
        // Canonicalize aliases ('real-exam', 'real-mode', …) so they match the
        // catalog names the category defaults return.
        $mode = Exam::normalizeModeName($mode) ?? $mode;

        $exam = Exam::with('category')->findOrFail($examId);
        $category = $exam->category;

        $allowedModes = $category->getAllowedModes();
        if (!in_array($mode, $allowedModes)) {
            return [
                'success' => false,
                'message' => "Mode '{$mode}' is not allowed for category '{$category->name}'. Allowed modes: " . implode(', ', $allowedModes),
                'status' => 422,
            ];
        }

        if ($mode === 'gaming') {
            $user = \App\Models\User::findOrFail($userId);
            if (!$user->isPremium()) {
                return [
                    'success' => false,
                    'message' => 'Game Mode requires a premium subscription.',
                    'premium_required' => true,
                    'status' => 403,
                ];
            }
        }

        if ($exam->isTimeExpired()) {
            return [
                'success' => false,
                'message' => 'This Quiz has expired. The time limit has been reached.',
                'exam' => [
                    'id' => $exam->id,
                    'title' => $exam->exam_title,
                    'category' => $exam->category->name,
                    'countdown_type' => $exam->category->countdown_type,
                    'next_end_time' => $exam->category->getNextEndTime(),
                ],
                'status' => 422,
            ];
        }

        if ($exam->isTimeLimitedQuiz()) {
            $existingAttempt = ExamAttempt::where('user_id', $userId)
                ->where('exam_id', $examId)
                ->whereIn('status', ['started', 'in_progress', 'completed'])
                ->first();

            if ($existingAttempt) {
                return [
                    'success' => false,
                    'message' => 'You can only attempt this quiz once. Your previous attempt is already recorded.',
                    'existing_attempt' => $existingAttempt,
                    'status' => 422,
                ];
            }
        }

        $ongoingAttempt = ExamAttempt::where('user_id', $userId)
            ->where('exam_id', $examId)
            ->whereIn('status', ['started', 'in_progress'])
            ->first();

        if ($ongoingAttempt) {
            return [
                'success' => false,
                'message' => 'You already have an ongoing attempt for this exam',
                'attempt' => $ongoingAttempt,
                'status' => 422,
            ];
        }

        $questionCount = $exam->questions()->count();
        $effectiveTimeLimit = $exam->getEffectiveTimeLimit();

        $attempt = ExamAttempt::create([
            'user_id' => $userId,
            'exam_id' => $examId,
            // exam_attempts.mode is enum(...,'real_exam') — map the canonical
            // catalog name back to the enum spelling.
            'mode' => $mode === 'real_state' ? 'real_exam' : $mode,
            'source' => $source,
            'start_time' => now(),
            'expires_at' => $exam->getExpiresAtFor(),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => $questionCount,
            'time_taken' => 0,
        ]);

        UserActivityLog::create([
            'user_id' => $userId,
            'activity_type' => 'exam_started',
            'description' => 'Started exam: ' . $exam->exam_title,
            'reference_id' => $attempt->id,
            'metadata' => [
                'exam_category' => $exam->category->name,
                'is_time_limited' => $exam->isTimeLimitedQuiz(),
                'time_limit_minutes' => $effectiveTimeLimit,
                'has_countdown' => $exam->hasCountdownEnabled(),
                'remaining_seconds' => $exam->getRemainingTimeSeconds(),
            ],
        ]);

        return [
            'success' => true,
            'attempt' => $attempt,
            'exam' => [
                'id' => $exam->id,
                'title' => $exam->exam_title,
                'effective_time_limit' => $effectiveTimeLimit,
                'is_time_limited_quiz' => $exam->isTimeLimitedQuiz(),
                'has_countdown' => $exam->hasCountdownEnabled(),
                'remaining_time_seconds' => $exam->getRemainingTimeSeconds(),
                'next_end_time' => $exam->category->getNextEndTime(),
                'formatted_remaining_time' => $exam->category->getFormattedRemainingTime(),
            ],
        ];
    }

    public function submitExam(ExamAttempt $attempt, array $answers, int $userId): array
    {
        if ($attempt->status === 'completed') {
            return ['success' => false, 'message' => 'This exam attempt is already completed', 'status' => 422];
        }

        if ($attempt->user_id != $userId) {
            return ['success' => false, 'message' => 'Unauthorized', 'status' => 403];
        }

        $exam = Exam::with('category')->findOrFail($attempt->exam_id);

        // Auto-submit if time has expired (server-side enforcement)
        $timeExpired = $attempt->hasTimeExpired();
        if ($timeExpired) {
            $attempt->update(['time_expired' => true]);
        }

        $result = $this->processExamCompletion($attempt, $answers);

        return [
            'success' => true,
            'message' => $timeExpired ? 'Time expired. Exam auto-submitted.' : 'Exam completed successfully',
            'time_expired' => $timeExpired,
            'score' => $attempt->fresh()->score,
            'correct_answers' => $result['correct_answers'],
            'wrong_answers' => $result['wrong_answers'],
            'skipped_answers' => $result['skipped_answers'],
            'total_questions' => $result['total_questions'],
        ];
    }

    /**
     * Auto-submit all expired in-progress attempts.
     * Should be called by a scheduled command or middleware.
     */
    public function autoSubmitExpiredAttempts(): int
    {
        $expiredAttempts = ExamAttempt::whereIn('status', ['started', 'in_progress'])
            ->with('exam')
            ->get()
            ->filter(fn ($attempt) => $attempt->hasTimeExpired())
            ->values();

        $count = 0;
        foreach ($expiredAttempts as $attempt) {
            try {
                $attempt->update(['time_expired' => true]);
                $this->processExamCompletion($attempt, []);
                $count++;
            } catch (\Exception $e) {
                Log::error("Auto-submit failed for attempt {$attempt->id}: " . $e->getMessage());
            }
        }

        return $count;
    }

    private function processExamCompletion(ExamAttempt $attempt, array $answers): array
    {
        $submissionService = app(ExamSubmissionService::class);
        return $submissionService->processSubmission($attempt, $answers);
    }

    public function getExamStatistics(int $examId): array
    {
        $totalAttempts = ExamAttempt::where('exam_id', $examId)->count();
        $uniqueStudents = ExamAttempt::where('exam_id', $examId)->distinct('user_id')->count('user_id');
        $completedAttempts = ExamAttempt::where('exam_id', $examId)->where('status', 'completed')->count();
        $averageScore = ExamAttempt::where('exam_id', $examId)->where('status', 'completed')->avg('score');
        $averageTime = ExamAttempt::where('exam_id', $examId)->where('status', 'completed')->avg('time_taken');

        $attemptsByStatus = ExamAttempt::where('exam_id', $examId)
            ->select('status')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('status')
            ->paginate(10);

        $topPerformers = ExamAttempt::where('exam_id', $examId)
            ->where('status', 'completed')
            ->with(['user:id,name,email'])
            ->orderBy('score', 'desc')
            ->limit(10)
            ->paginate(10);

        return [
            'total_attempts' => $totalAttempts,
            'unique_students' => $uniqueStudents,
            'completed_attempts' => $completedAttempts,
            'average_score' => round($averageScore ?? 0, 2),
            'average_time' => round($averageTime ?? 0, 2),
            'attempts_by_status' => $attemptsByStatus,
            'top_performers' => $topPerformers,
        ];
    }

    public function getStudentPerformance(int $userId): array
    {
        $totalAttempts = ExamAttempt::where('user_id', $userId)->count();
        $completedAttempts = ExamAttempt::where('user_id', $userId)->where('status', 'completed')->count();
        $averageScore = ExamAttempt::where('user_id', $userId)->where('status', 'completed')->avg('score');
        $averageTime = ExamAttempt::where('user_id', $userId)->where('status', 'completed')->avg('time_taken');

        $recentAttempts = ExamAttempt::where('user_id', $userId)
            ->with(['exam', 'exam.category'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->paginate(10);

        $performanceByExam = ExamAttempt::where('user_id', $userId)
            ->where('status', 'completed')
            ->join('exams', 'exam_attempts.exam_id', '=', 'exams.id')
            ->join('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
            ->select('exams.exam_title', 'exam_categories.name as category_name')
            ->selectRaw('AVG(exam_attempts.score) as avg_score')
            ->selectRaw('COUNT(*) as attempts')
            ->groupBy('exams.id', 'exams.exam_title', 'exam_categories.name')
            ->paginate(10);

        return [
            'total_attempts' => $totalAttempts,
            'completed_attempts' => $completedAttempts,
            'completion_rate' => $totalAttempts > 0 ? round(($completedAttempts / $totalAttempts) * 100, 2) : 0,
            'average_score' => round($averageScore ?? 0, 2),
            'average_time' => round($averageTime ?? 0, 2),
            'recent_attempts' => $recentAttempts,
            'performance_by_exam' => $performanceByExam,
        ];
    }

    public function getOngoingAttempts(int $perPage = 10): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        return ExamAttempt::whereIn('status', ['started', 'in_progress'])
            ->with(['user', 'exam', 'exam.category'])
            ->orderBy('start_time', 'asc')
            ->paginate($perPage);
    }

    public function abandonAttempt(ExamAttempt $attempt): ExamAttempt
    {
        $attempt->update([
            'end_time' => now(),
            'status' => 'abandoned',
        ]);

        UserActivityLog::create([
            'user_id' => $attempt->user_id,
            'activity_type' => 'exam_abandoned',
            'description' => 'Abandoned exam attempt',
            'reference_id' => $attempt->id,
        ]);

        return $attempt;
    }

    public function getResult(ExamAttempt $attempt): array
    {
        return [
            'score' => $attempt->score,
            'correct_answers' => $attempt->correct_answers ?? 0,
            'wrong_answers' => $attempt->wrong_answers ?? 0,
            'skipped' => $attempt->skipped_answers ?? 0,
            'total_questions' => $attempt->total_questions ?? 0,
            'exam_title' => $attempt->exam->exam_title ?? null,
            'completed_at' => $attempt->end_time,
        ];
    }

    public function getQuestionAnalytics(int $examId): array
    {
        $statistics = QuestionStat::where('exam_id', $examId)
            ->with(['question:id,question_text,question_type'])
            ->paginate(10);

        $analytics = $statistics->map(function ($stat) {
            return [
                'question_id' => $stat->question_id,
                'question_text' => $stat->question->question_text ?? null,
                'question_type' => $stat->question->question_type ?? null,
                'total_attempts' => $stat->total_attempts,
                'unique_users_count' => $stat->unique_users_count,
                'correct_answers' => $stat->correct_answers,
                'wrong_answers' => $stat->wrong_answers,
                'skipped_answers' => $stat->skipped_answers,
                'difficulty_index' => round($stat->difficulty_index, 4),
                'difficulty_classification' => ExamSubmissionService::getDifficultyClassification($stat->difficulty_index),
            ];
        });

        return [
            'exam_id' => $examId,
            'questions' => $analytics,
        ];
    }

    public function getOptionAnalytics(int $questionId): array
    {
        $optionStats = OptionStatistic::where('question_id', $questionId)
            ->with(['option:id,option_text,is_correct'])
            ->paginate(10);

        $analytics = $optionStats->map(function ($stat) {
            return [
                'option_id' => $stat->option_id,
                'option_text' => $stat->option->option_text ?? null,
                'is_correct' => $stat->option->is_correct ?? false,
                'selected_count' => $stat->selected_count,
            ];
        });

        return [
            'question_id' => $questionId,
            'options' => $analytics,
        ];
    }

    public function getByDayOfWeek(): array
    {
        return ExamAttempt::select(
            DB::raw('DAYNAME(created_at) as day'),
            DB::raw('COUNT(*) as count')
        )
            ->where('created_at', '>=', now()->subDays(30))
            ->groupBy('day')
            ->orderBy(DB::raw('DAYOFWEEK(created_at)'))
            ->get()
            ->toArray();
    }
}
