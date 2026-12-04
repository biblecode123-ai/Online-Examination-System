<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExamAttemptResource;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Leaderboard;
use App\Models\OptionStatistic;
use App\Models\QuestionStat;
use App\Models\UserActivityLog;
use App\Services\ExamSubmissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ExamAttemptController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection
     */
    public function index(): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $attempts = ExamAttempt::with(['user', 'exam', 'exam.category'])->paginate(10);

        return ExamAttemptResource::collection($attempts);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return ExamAttemptResource|\Illuminate\Http\JsonResponse
     */
    public function store(Request $request): ExamAttemptResource|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'student_id' => 'required|exists:users,id',
            'exam_id' => 'required|exists:exams,id',
            'start_time' => 'required|date',
            'end_time' => 'nullable|date|after:start_time',
            'score' => 'nullable|integer|min:0',
            'total_questions' => 'required|integer|min:1',
            'correct_answers' => 'nullable|integer|min:0',
            'status' => 'required|in:started,in_progress,completed,expired,abandoned',
            'time_taken' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempt = ExamAttempt::create($request->all());

        return new ExamAttemptResource($attempt);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return ExamAttemptResource
     */
    public function show($id): ExamAttemptResource
    {
        $attempt = ExamAttempt::with(['user', 'exam', 'exam.category', 'studentAnswers'])->findOrFail($id);

        // SECURITY: Authorize access to prevent IDOR
        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && $attempt->user_id !== $user->id) {
            abort(403, 'Unauthorized access to this exam attempt.');
        }

        return new ExamAttemptResource($attempt);
    }

    /**
     * Get security/integrity events for an attempt.
     * Admin-only: returns the full event timeline with severity, weights,
     * and metadata for the CMS security viewer.
     */
    public function getEvents($id): \Illuminate\Http\JsonResponse
    {
        $attempt = \App\Models\ExamAttempt::findOrFail($id);

        $events = \App\Models\ExamAttemptEvent::where('attempt_id', $id)
            ->orderBy('occurred_at', 'asc')
            ->get();

        // Aggregate stats
        $violationEvents = $events->filter(fn ($e) => $e->violation_weight > 0);
        $totalViolationWeight = $violationEvents->sum('violation_weight');
        $eventCounts = $events->groupBy('event_type')->map->count();
        $severityCounts = $events->groupBy('severity')->map->count();

        return response()->json([
            'data' => $events,
            'meta' => [
                'attempt_id' => $attempt->id,
                'student' => $attempt->user ? ['id' => $attempt->user->id, 'name' => $attempt->user->name, 'email' => $attempt->user->email] : null,
                'exam' => $attempt->exam ? ['id' => $attempt->exam->id, 'title' => $attempt->exam->exam_title] : null,
                'status' => $attempt->attempt_status ?? $attempt->status,
                'score' => $attempt->score,
                'violation_score' => (int) $attempt->violation_score,
                'total_events' => $events->count(),
                'violation_event_count' => $violationEvents->count(),
                'total_violation_weight' => $totalViolationWeight,
                'event_counts' => $eventCounts,
                'severity_counts' => $severityCounts,
                'started_at' => $attempt->start_time?->toIso8601String(),
                'ended_at' => optional($attempt->end_time ?? $attempt->completed_at)->toIso8601String(),
                'auto_submitted' => (bool) $attempt->auto_submitted_at,
            ],
        ]);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return ExamAttemptResource|\Illuminate\Http\JsonResponse
     */
    public function update(Request $request, $id): ExamAttemptResource|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'sometimes|required|exists:users,id',
            'exam_id' => 'sometimes|required|exists:exams,id',
            'start_time' => 'sometimes|required|date',
            'end_time' => 'nullable|date|after:start_time',
            'score' => 'nullable|integer|min:0',
            'total_questions' => 'sometimes|required|integer|min:1',
            'correct_answers' => 'nullable|integer|min:0',
            'status' => 'sometimes|required|in:started,in_progress,completed,expired,abandoned',
            'time_taken' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempt = ExamAttempt::findOrFail($id);
        $attempt->update($request->all());

        return new ExamAttemptResource($attempt);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function destroy($id): \Illuminate\Http\JsonResponse
    {
        $attempt = ExamAttempt::findOrFail($id);
        $attempt->delete();

        return response()->json(['message' => 'Exam attempt deleted successfully']);
    }

    /**
     * Get exam attempts for a specific student.
     *
     * @param  int  $userId
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
     */
    public function studentAttempts($userId): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['user_id' => $userId], [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempts = ExamAttempt::where('user_id', $userId)
            ->with(['exam', 'exam.category'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return ExamAttemptResource::collection($attempts);
    }

    /**
     * Get current authenticated user's exam attempts.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function getMyAttempts(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        
        $attempts = ExamAttempt::where('user_id', $user->id)
            ->with(['exam', 'exam.category'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
            'success' => true,
            'data' => ExamAttemptResource::collection($attempts),
            'message' => 'Your exam attempts retrieved successfully'
        ]);
    }

    /**
     * Get exam attempts for a specific exam.
     *
     * @param  int  $examId
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
     */
    public function examAttempts($examId): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['exam_id' => $examId], [
            'exam_id' => 'required|exists:exams,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempts = ExamAttempt::where('exam_id', $examId)
            ->with(['user', 'exam.category'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return ExamAttemptResource::collection($attempts);
    }

    public function startExam(Request $request): ExamAttemptResource|\Illuminate\Http\JsonResponse
    {
        // Get user_id from authenticated user
        $userId = $request->user()->id;

        $validator = Validator::make($request->all(), [
            'exam_id' => 'required|exists:exams,id',
            // Aliases ('real-exam', 'real-mode', 'real_exam', …) are accepted
            // here and canonicalized below — the pages send all of them.
            'mode' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Canonical catalog name (study, test, gaming, real_state).
        $mode = Exam::normalizeModeName($request->mode);

        $exam = Exam::with('category')->findOrFail($request->exam_id);
        $category = $exam->category;

        // SaaS Rule: Validate mode
        $allowedModes = $category->getAllowedModes();
        if (!in_array($mode, $allowedModes, true)) {
            return response()->json([
                'success' => false,
                'message' => "Mode '{$request->mode}' is not allowed for category '{$category->name}'. Allowed modes: " . implode(', ', $allowedModes),
            ], 422);
        }

        // SaaS Rule: Game Mode requires Premium
        if ($mode === 'gaming') {
            $user = User::findOrFail($userId);
            if (!$user->isPremium()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Game Mode requires a premium subscription.',
                    'premium_required' => true,
                ], 403);
            }
        }

        // Check if exam is a time-limited quiz and if time has expired
        if ($exam->isTimeExpired()) {
            return response()->json([
                'message' => 'This Quiz has expired. The time limit has been reached.',
                'exam' => [
                    'id' => $exam->id,
                    'title' => $exam->exam_title,
                    'category' => $exam->category->name,
                    'countdown_type' => $exam->category->countdown_type,
                    'next_end_time' => $exam->category->getNextEndTime(),
                ],
            ], 422);
        }

        // For time-limited quizzes, check if user already has an attempt
        if ($exam->isTimeLimitedQuiz()) {
            $existingAttempt = ExamAttempt::where('user_id', $userId)
                ->where('exam_id', $request->exam_id)
                ->whereIn('status', ['started', 'in_progress', 'completed'])
                ->first();

            if ($existingAttempt) {
                return response()->json([
                    'message' => 'You can only attempt this quiz once. Your previous attempt is already recorded.',
                    'existing_attempt' => new ExamAttemptResource($existingAttempt),
                ], 422);
            }
        }

        $ongoingAttempt = ExamAttempt::where('user_id', $userId)
            ->where('exam_id', $request->exam_id)
            ->whereIn('status', ['started', 'in_progress'])
            ->first();

        if ($ongoingAttempt) {
            return response()->json([
                'message' => 'You already have an ongoing attempt for this exam',
                'attempt' => new ExamAttemptResource($ongoingAttempt),
            ], 422);
        }

        $questionCount = $exam->questions()->count();

        // Get effective time limit for this exam
        $effectiveTimeLimit = $exam->getEffectiveTimeLimit();

        // exam_attempts.mode is enum('study','test','gaming','real_exam') —
        // store the enum-compatible spelling of the canonical name.
        $attemptMode = $mode === 'real_state' ? 'real_exam' : $mode;

        $attempt = ExamAttempt::create([
            'user_id' => $userId,
            'exam_id' => $request->exam_id,
            'mode' => $attemptMode,
            'source' => $request->header('X-Source') ?? $request->get('source_context'),
            'start_time' => now(),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => $questionCount,
            'time_taken' => 0,
        ]);

        UserActivityLog::create([
            'user_id' => $userId,
            'activity_type' => 'exam_started',
            'description' => 'Started exam: '.$exam->exam_title,
            'reference_id' => $attempt->id,
            'metadata' => [
                'exam_category' => $exam->category->name,
                'is_time_limited' => $exam->isTimeLimitedQuiz(),
                'time_limit_minutes' => $effectiveTimeLimit,
                'has_countdown' => $exam->hasCountdownEnabled(),
                'remaining_seconds' => $exam->getRemainingTimeSeconds(),
            ],
        ]);

        return response()->json([
            'attempt' => new ExamAttemptResource($attempt),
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
        ]);
    }

    /**
     * Submit/complete an exam attempt.
     */
    public function submitExam(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'answers' => 'required|array',
            'answers.*.question_id' => 'required|integer|exists:questions,id',
            'answers.*.selected_option_id' => 'nullable|integer|exists:question_options,id',
            'answers.*.answer_text' => 'nullable|string',
            'time_taken' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempt = ExamAttempt::findOrFail($id);

        if ($attempt->status === 'completed') {
            return response()->json(['message' => 'This exam attempt is already completed'], 422);
        }

        $userId = $request->user()->id ?? $request->user_id;
        if ($attempt->user_id != $userId) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $exam = Exam::findOrFail($attempt->exam_id);
        $modeName = $attempt->examMode ? $attempt->examMode->name : null;
        if (in_array($modeName, ['test', 'gaming']) && $exam->total_time) {
            $elapsedTime = $attempt->start_time ? now()->diffInMinutes($attempt->start_time) : 0;
            if ($elapsedTime > $exam->total_time) {
                return response()->json(['message' => 'Time limit exceeded'], 422);
            }
        }

        // Process the exam completion
        $result = $this->processExamCompletion($attempt, $request);

        return response()->json([
            'message' => 'Exam completed successfully',
            'score' => $attempt->score,
            'correct_answers' => $result['correct_answers'],
            'wrong_answers' => $result['wrong_answers'],
            'skipped_answers' => $result['skipped_answers'],
            'total_questions' => $result['total_questions'],
            'attempt' => new ExamAttemptResource($attempt),
        ]);
    }

    /**
     * Process exam completion logic
     */
    private function processExamCompletion($attempt, $request)
    {
        // Implementation would go here
        return [
            'correct_answers' => 0,
            'wrong_answers' => 0,
            'skipped_answers' => 0,
            'total_questions' => $attempt->total_questions,
        ];
    }

    /**
     * Get exam statistics
     *
     * @param  int  $examId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getExamStatistics($examId): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['exam_id' => $examId], [
            'exam_id' => 'required|exists:exams,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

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

        return response()->json([
            'total_attempts' => $totalAttempts,
            'unique_students' => $uniqueStudents,
            'completed_attempts' => $completedAttempts,
            'average_score' => round($averageScore ?? 0, 2),
            'average_time' => round($averageTime ?? 0, 2),
            'attempts_by_status' => $attemptsByStatus,
            'top_performers' => $topPerformers,
        ]);
    }

    /**
     * Get performance for a specific student.
     *
     * @param  int  $userId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStudentPerformance($userId): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['user_id' => $userId], [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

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

        return response()->json([
            'total_attempts' => $totalAttempts,
            'completed_attempts' => $completedAttempts,
            'completion_rate' => $totalAttempts > 0 ? round(($completedAttempts / $totalAttempts) * 100, 2) : 0,
            'average_score' => round($averageScore ?? 0, 2),
            'average_time' => round($averageTime ?? 0, 2),
            'recent_attempts' => ExamAttemptResource::collection($recentAttempts),
            'performance_by_exam' => $performanceByExam,
        ]);
    }

    /**
     * Get ongoing exam attempts.
     */
    public function getOngoingAttempts()
    {
        $ongoingAttempts = ExamAttempt::whereIn('status', ['started', 'in_progress'])
            ->with(['user', 'exam', 'exam.category'])
            ->orderBy('start_time', 'asc')
            ->paginate(10);

        return ExamAttemptResource::collection($ongoingAttempts);
    }

    /**
     * Abandon an exam attempt.
     */
    public function abandonAttempt($id)
    {
        $attempt = ExamAttempt::findOrFail($id);

        // SECURITY: Authorize access to prevent IDOR
        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && $attempt->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($attempt->status === 'completed') {
            return response()->json(['message' => 'Cannot abandon a completed exam attempt'], 422);
        }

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

        return new ExamAttemptResource($attempt);
    }

    /**
     * Get the result of an exam attempt.
     */
    public function getResult($id)
    {
        $attempt = ExamAttempt::with(['exam'])->findOrFail($id);

        // SECURITY: Authorize access to prevent IDOR
        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && $attempt->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($attempt->status !== 'completed') {
            return response()->json(['message' => 'This exam attempt is not yet completed'], 422);
        }

        return response()->json([
            'score' => $attempt->score,
            'correct_answers' => $attempt->correct_answers ?? 0,
            'wrong_answers' => $attempt->wrong_answers ?? 0,
            'skipped' => $attempt->skipped_answers ?? 0,
            'total_questions' => $attempt->total_questions ?? 0,
            'exam_title' => $attempt->exam->exam_title ?? null,
            'completed_at' => $attempt->end_time,
        ]);
    }

    /**
     * Get question analytics for an exam.
     */
    public function getQuestionAnalytics($examId)
    {
        $validator = Validator::make(['exam_id' => $examId], [
            'exam_id' => 'required|exists:exams,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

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

        return response()->json([
            'exam_id' => $examId,
            'questions' => $analytics,
        ]);
    }

    /**
     * Get option statistics for a specific question.
     */
    public function getOptionAnalytics($questionId)
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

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

        return response()->json([
            'question_id' => $questionId,
            'options' => $analytics,
        ]);
    }
    /**
     * Get exam attempts count by day of week.
     */
    public function getByDayOfWeek()
    {
        try {
            $data = ExamAttempt::select(
                DB::raw('DAYNAME(created_at) as day'),
                DB::raw('COUNT(*) as count')
            )
                ->where('created_at', '>=', now()->subDays(30))
                ->groupBy('day')
                ->orderBy(DB::raw('DAYOFWEEK(created_at)'))
                ->get();

            return response()->json([
                'success' => true,
                'data' => $data,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve analytics',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
