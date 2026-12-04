<?php

namespace App\Http\Controllers\Api\V1\Exam;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\ExamAttemptResource;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\ExamMode;
use App\Models\Leaderboard;
use App\Models\OptionStatistic;
use App\Models\QuestionFlag;
use App\Models\QuestionStat;
use App\Models\StudentAnswer;
use App\Models\UserActivityLog;
use App\Services\ExamSubmissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class ExamAttemptController extends BaseController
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
    public function show($id): \Illuminate\Http\JsonResponse
    {
        $attempt = ExamAttempt::with(['user', 'exam', 'exam.category', 'studentAnswers'])->findOrFail($id);

        // SECURITY: Authorize access to prevent IDOR
        $user = auth()->user();
        if ($user && $user->hasRole('student') && $attempt->user_id !== $user->id) {
            abort(403, 'Unauthorized access to this exam attempt.');
        }

        $recommendationService = app(\App\Services\Exam\ExamAttemptShortNoteRecommendationService::class);
        $recommendedNotes = $attempt->status === 'completed' ? $recommendationService->getRecommendations($attempt->id) : [];

        return response()->json([
            'data' => new ExamAttemptResource($attempt),
            'recommended_short_notes' => $recommendedNotes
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
            ->with(['exam', 'exam.category', 'examMode'])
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
            ->with(['exam', 'exam.category', 'examMode'])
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
            'mode' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = Exam::with(['category', 'allowedModes'])->findOrFail($request->exam_id);
        $category = $exam->category;

        // Normalize any client alias (real-exam / real_exam / real_state ...) to
        // the canonical catalog name, then resolve the catalog row. The mode
        // column on attempts is the exam_mode_id FK — it must be persisted,
        // otherwise mode-based analytics silently lose every attempt.
        $modeName = Exam::normalizeModeName($request->mode);
        $examMode = $modeName ? ExamMode::where('name', $modeName)->first() : null;

        if (!$examMode) {
            return response()->json([
                'success' => false,
                'message' => "Unknown exam mode '{$request->mode}'.",
            ], 422);
        }

        // ── ACCESS: department ownership + Premium preview decided by the one
        // authority (ExamAccessService). A non-Premium student in a Premium-
        // eligible department MAY start: the attempt is capped to the first N
        // questions they are allowed to see (questions 11+ stay locked).
        $access = \App\Services\Exam\ExamAccessService::decideFor($request->user(), $exam);

        if (! $access->allowed) {
            return response()->json([
                'success' => false,
                'message' => $access->message,
                'error_code' => $access->code,
            ], 403);
        }

        // Per-exam mode enforcement (explicit configuration, falling back to
        // category defaults). The frontend list is advisory only — never trust it.
        $allowedModes = $exam->getAllowedModeNames();
        if (!in_array($modeName, $allowedModes, true)) {
            return response()->json([
                'success' => false,
                'message' => "Mode '{$modeName}' is not allowed for this exam. Allowed modes: " . implode(', ', $allowedModes),
            ], 422);
        }

        // SaaS Rule: Game Mode requires Premium — EXCEPT for the quiz
        // category: quizzes ARE the gamified surface and were playable by any
        // entitled student through the quiz engine (QuizService::start only
        // checks audience entitlement, never premium). Routing quizzes through
        // gaming mode must not silently paywall them.
        if ($request->mode === 'gaming' && ! $exam->isQuiz()) {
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

        // QUIZ CATEGORY: attempts run through the standard exam flow in gaming
        // mode (the only mode the quiz category allows). The quiz-engine's
        // once-only semantics are mirrored here: an ongoing attempt resumes
        // (200, not the generic 422) and a completed attempt blocks re-entry.
        if ($exam->isQuiz()) {
            $quizExisting = ExamAttempt::where('user_id', $userId)
                ->where('exam_id', $request->exam_id)
                ->whereIn('status', ['started', 'in_progress'])
                ->first();

            if ($quizExisting) {
                return response()->json([
                    'attempt' => new ExamAttemptResource($quizExisting),
                    'resumed' => true,
                ]);
            }

            $quizCompleted = ExamAttempt::where('user_id', $userId)
                ->where('exam_id', $request->exam_id)
                ->where('status', 'completed')
                ->exists();

            if ($quizCompleted) {
                return response()->json([
                    'message' => 'You have already completed this Quiz.',
                    'error_code' => 'QUIZ_ALREADY_COMPLETED',
                ], 422);
            }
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

        $accessQuestionIds = \App\Services\Exam\ExamAccessService::attemptQuestionIds($request->user(), $exam);
        $questionCount = $accessQuestionIds ? count($accessQuestionIds) : $exam->questions()->count();

        // Get effective time limit for this exam
        $effectiveTimeLimit = $exam->getEffectiveTimeLimit();

        $attempt = ExamAttempt::create([
            'user_id' => $userId,
            'exam_id' => $request->exam_id,
            'exam_mode_id' => $examMode->id,
            // exam_attempts.mode is enum('study','test','gaming','real_exam')
            // and defaults to 'test' — keep it in sync with exam_mode_id or
            // every non-test attempt (study/gaming/real) is recorded as 'test',
            // breaking mode-based analytics and the answer-key security gates.
            'mode' => $modeName === 'real_state' ? 'real_exam' : $modeName,
            'source' => $request->header('X-Source') ?? $request->get('source_context'),
            'start_time' => now(),
            'expires_at' => $exam->getExpiresAtFor(),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => $questionCount,
            'access_question_ids' => $accessQuestionIds,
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

        $userId = $request->user()->id; // never trust a client-sent user_id
        if ($attempt->user_id != $userId) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $exam = Exam::findOrFail($attempt->exam_id);

        // ── ACCESS: the attempt must still be allowed under the CURRENT rules
        // (the same decision that capped it at start).
        $access = \App\Services\Exam\ExamAccessService::decideFor($request->user(), $exam);
        if (! $access->allowed) {
            return response()->json([
                'success' => false,
                'message' => $access->message,
                'error_code' => $access->code,
            ], 403);
        }

        // Auto-submit if time has expired (server-side enforcement)
        $timeExpired = $attempt->hasTimeExpired();
        if ($timeExpired) {
            $attempt->update(['time_expired' => true]);
        }

        // Process the exam completion
        $result = $this->processExamCompletion($attempt, $request);

        // QUIZ: a Quiz attempted through the standard exam flow earns the same
        // gamification as the quiz-engine path (XP per correct answer, streak,
        // milestone, league contribution). All awards are idempotent, so re-running
        // this endpoint can never double-award. No-op for every other category.
        app(\App\Services\Quiz\QuizService::class)->awardForCompletedAttempt($attempt->fresh());

        return response()->json([
            'message' => $timeExpired ? 'Time expired. Exam auto-submitted.' : 'Exam completed successfully',
            'time_expired' => $timeExpired,
            'score' => $attempt->fresh()->score,
            'correct_answers' => $result['correct_answers'],
            'wrong_answers' => $result['wrong_answers'],
            'skipped_answers' => $result['skipped_answers'],
            'total_questions' => $result['total_questions'],
            'attempt' => new ExamAttemptResource($attempt->fresh()),
        ]);
    }

    /**
     * Process exam completion logic
     */
    private function processExamCompletion($attempt, $request)
    {
        $submissionService = app(\App\Services\ExamSubmissionService::class);
        return $submissionService->processSubmission($attempt, $request->input('answers', []));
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
            ->with(['exam', 'exam.category', 'examMode'])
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
        if ($user && $user->hasRole('student') && $attempt->user_id !== $user->id) {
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
        if ($user && $user->hasRole('student') && $attempt->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Audience entitlement: only reveal results while the user holds the plan
        if ($attempt->exam) {
            $student = $user ?? ($attempt->user_id ? \App\Models\User::find($attempt->user_id) : null);
            if (! \App\Services\EntitlementService::canAccess($student, $attempt->exam->audience ?? 'public', $attempt->exam)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your current subscription plan does not include access to this exam.',
                    'error_code' => 'INSUFFICIENT_ENTITLEMENT',
                ], 403);
            }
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

    /**
     * Flag a question during an exam attempt for review.
     */
    public function flagQuestion(Request $request, $attemptId)
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|integer|exists:questions,id',
            'flag_type' => 'nullable|string|in:review,unclear,incorrect,other',
            'note' => 'nullable|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempt = ExamAttempt::findOrFail($attemptId);
        $user = $request->user();

        if ($attempt->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $flag = QuestionFlag::updateOrCreate(
            [
                'attempt_id' => $attemptId,
                'question_id' => $request->question_id,
                'user_id' => $user->id,
            ],
            [
                'flag_type' => $request->input('flag_type', 'review'),
                'note' => $request->input('note'),
            ]
        );

        return response()->json([
            'success' => true,
            'message' => 'Question flagged successfully',
            'flag' => $flag,
        ]);
    }

    /**
     * Get all flags for an attempt.
     */
    public function getFlags(Request $request, $attemptId)
    {
        $attempt = ExamAttempt::findOrFail($attemptId);
        $user = $request->user();

        if ($attempt->user_id !== $user->id && !$user->hasRole(['admin', 'teacher'])) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $flags = QuestionFlag::where('attempt_id', $attemptId)
            ->with('question:id,question_text,question_type')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $flags,
        ]);
    }

    /**
     * Extend time for an exam attempt (admin only).
     */
    public function extendTime(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'additional_minutes' => 'required|integer|min:1|max:120',
            'reason' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempt = ExamAttempt::findOrFail($id);

        if ($attempt->status === 'completed') {
            return response()->json(['message' => 'Cannot extend time for a completed attempt'], 422);
        }

        $additionalSeconds = $request->additional_minutes * 60;
        $newExtraTime = ($attempt->extra_time_used ?? 0) + $additionalSeconds;

        $attempt->update([
            'extra_time_used' => $newExtraTime,
            'expires_at' => $attempt->expires_at ? $attempt->expires_at->copy()->addSeconds($additionalSeconds) : now()->addMinutes((int) $request->additional_minutes),
        ]);

        UserActivityLog::create([
            'user_id' => auth()->id(),
            'activity_type' => 'exam_time_extended',
            'description' => "Extended time by {$request->additional_minutes} minutes",
            'reference_id' => $attempt->id,
            'metadata' => [
                'additional_minutes' => $request->additional_minutes,
                'reason' => $request->reason,
                'total_extra_time' => $newExtraTime,
            ],
        ]);

        return response()->json([
            'success' => true,
            'message' => "Time extended by {$request->additional_minutes} minutes",
            'extra_time_used' => $newExtraTime,
            'expires_at' => $attempt->fresh()->expires_at,
            'remaining_time' => $attempt->fresh()->getRemainingTime(),
        ]);
    }

    /**
     * Manually grade an essay/matching question (admin/teacher only).
     */
    public function manualGrade(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|integer|exists:questions,id',
            'is_correct' => 'required|boolean',
            'points' => 'required|integer|min:0',
            'feedback' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempt = ExamAttempt::findOrFail($id);

        if ($attempt->status !== 'completed') {
            return response()->json(['message' => 'Can only grade completed attempts'], 422);
        }

        $studentAnswer = StudentAnswer::where('attempt_id', $id)
            ->where('question_id', $request->question_id)
            ->first();

        if (!$studentAnswer) {
            return response()->json(['message' => 'No answer found for this question'], 404);
        }

        $studentAnswer->update([
            'is_correct' => $request->is_correct,
            'points' => $request->points,
        ]);

        // Recalculate attempt score
        $totalScore = StudentAnswer::where('attempt_id', $id)->sum('points');
        $maxPoints = DB::table('exam_questions')
            ->where('exam_id', $attempt->exam_id)
            ->sum('points');
        $percentageScore = $maxPoints > 0 ? round(($totalScore / $maxPoints) * 100, 2) : 0;

        $correctAnswers = StudentAnswer::where('attempt_id', $id)->where('is_correct', true)->count();
        $wrongAnswers = StudentAnswer::where('attempt_id', $id)->where('is_correct', false)->count();

        $attempt->update([
            'score' => $percentageScore,
            'correct_answers' => $correctAnswers,
            'wrong_answers' => $wrongAnswers,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Answer graded successfully',
            'updated_score' => $percentageScore,
            'correct_answers' => $correctAnswers,
            'wrong_answers' => $wrongAnswers,
        ]);
    }

    /**
     * Teacher-scoped time extension for Real Exam attempts.
     *
     * Only the teacher who created the exam may extend time for attempts
     * on that exam. Supports both targeted (single attempt) and whole-exam
     * (all active attempts) extension via the `attempt_id` / `all_active`
     * flags. Idempotent: repeated calls accumulate the configured minutes.
     */
    public function teacherExtendTime(Request $request, $examId)
    {
        $teacher = $request->user();

        $validated = $request->validate([
            'additional_minutes' => 'required|integer|min:1|max:120',
            'reason' => 'nullable|string|max:255',
            'attempt_id' => 'nullable|integer|exists:exam_attempts,id',
            'all_active' => 'nullable|boolean',
        ]);

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->first();

        if (! $exam) {
            return response()->json(['message' => 'Exam not found or not owned by you'], 404);
        }

        if (! \App\Services\RealExam\RealExamService::isRealExam($exam)) {
            return response()->json(['message' => 'Time extension is only available for Real Exams'], 422);
        }

        $additionalSeconds = $validated['additional_minutes'] * 60;

        // Whole-exam extension: apply to every active attempt on this exam.
        if (!empty($validated['all_active'])) {
            $activeAttempts = ExamAttempt::where('exam_id', $exam->id)
                ->where('attempt_status', 'active')
                ->get();

            if ($activeAttempts->isEmpty()) {
                return response()->json(['message' => 'No active attempts found for this exam'], 422);
            }

            $updated = 0;
            foreach ($activeAttempts as $attempt) {
                $this->applyTimeExtension($attempt, $validated, $additionalSeconds);
                $updated++;
            }

            return response()->json([
                'success' => true,
                'message' => "Time extended by {$validated['additional_minutes']} minutes for {$updated} active attempt(s)",
                'extended_count' => $updated,
                'additional_minutes' => $validated['additional_minutes'],
                'reason' => $validated['reason'] ?? null,
            ]);
        }

        // Targeted single-attempt extension.
        $attempt = ExamAttempt::where('id', $validated['attempt_id'])
            ->where('exam_id', $exam->id)
            ->first();

        if (! $attempt) {
            return response()->json(['message' => 'Attempt not found for this exam'], 404);
        }

        if ($attempt->attempt_status !== 'active') {
            return response()->json(['message' => 'Can only extend time for active attempts'], 422);
        }

        $this->applyTimeExtension($attempt, $validated, $additionalSeconds);

        return response()->json([
            'success' => true,
            'message' => "Time extended by {$validated['additional_minutes']} minutes",
            'attempt_id' => $attempt->id,
            'extra_time_used' => $attempt->fresh()->extra_time_used,
            'expires_at' => $attempt->fresh()->expires_at,
            'remaining_time' => $attempt->fresh()->getRemainingTime(),
            'additional_minutes' => $validated['additional_minutes'],
            'reason' => $validated['reason'] ?? null,
        ]);
    }

    /**
     * Persist a time extension on a single attempt and audit-log it.
     */
    private function applyTimeExtension(ExamAttempt $attempt, array $validated, int $additionalSeconds): void
    {
        $newExtraTime = ($attempt->extra_time_used ?? 0) + $additionalSeconds;

        $attempt->update([
            'extra_time_used' => $newExtraTime,
            'expires_at' => $attempt->expires_at
                ? $attempt->expires_at->copy()->addSeconds($additionalSeconds)
                : now()->addSeconds($additionalSeconds),
        ]);

        UserActivityLog::create([
            'user_id' => auth()->id(),
            'activity_type' => 'exam_time_extended',
            'description' => "Extended time by {$validated['additional_minutes']} minutes",
            'reference_id' => $attempt->id,
            'metadata' => [
                'additional_minutes' => $validated['additional_minutes'],
                'reason' => $validated['reason'] ?? null,
                'total_extra_time' => $newExtraTime,
                'scope' => !empty($validated['all_active']) ? 'whole_exam' : 'single_attempt',
            ],
        ]);
    }

    /**
     * Auto-submit all expired in-progress attempts (admin/cron only).
     */
    public function autoSubmitExpired()
    {
        $attemptService = app(\App\Services\ExamAttempt\ExamAttemptService::class);
        $count = $attemptService->autoSubmitExpiredAttempts();

        return response()->json([
            'success' => true,
            'message' => "{$count} expired attempts auto-submitted",
            'auto_submitted_count' => $count,
        ]);
    }

    /**
     * Get detailed attempt result with question review.
     *
     * Returns the complete attempt details including each question,
     * student answers, correct answers, and explanations.
     *
     * @param int $attemptId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getAttemptResult($attemptId)
    {
        $attempt = ExamAttempt::with([
            'exam',
            'exam.category',
            'exam.course',
            'exam.department',
            'examMode',
        ])->find($attemptId);

        if (!$attempt) {
            return response()->json(['message' => 'Attempt not found'], 404);
        }

        // Authorization check
        $user = auth()->user();
        if ($user->hasRole('student') && $attempt->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Only completed attempts can show results
        if ($attempt->status !== 'completed') {
            return response()->json([
                'message' => 'Attempt not yet completed',
                'status' => $attempt->status,
            ], 422);
        }

        // Get all questions for this exam via pivot table
        $examQuestions = DB::table('exam_questions')
            ->where('exam_id', $attempt->exam_id)
            ->orderBy('order_number')
            ->get();

        $questionIds = $examQuestions->pluck('question_id')->toArray();

        // Get questions with their options and academic metadata
        $questions = \App\Models\Question::with([
            'options',
            'topic',
            'subTopic',
            'course',
            'chapter',
        ])->whereIn('id', $questionIds)
          ->get()
          ->keyBy('id');

        // Get student answers for this attempt
        $studentAnswers = StudentAnswer::with([
            'selectedOption',
            'question',
        ])->where('attempt_id', $attemptId)
          ->get()
          ->keyBy('question_id');

        // Build detailed question review
        $questionReview = [];
        $correctCount = 0;
        $incorrectCount = 0;
        $skippedCount = 0;
        $totalTimeSpent = 0;

        foreach ($examQuestions as $eq) {
            $questionId = $eq->question_id;
            $question = $questions->get($questionId);
            $studentAnswer = $studentAnswers->get($questionId);

            if (!$question) {
                continue; // Skip if question was deleted
            }

            // Find correct option
            $correctOption = $question->options->firstWhere('is_correct', true);

            // Determine answer status
            $answerStatus = 'unanswered';
            $isCorrect = false;
            $selectedOptionId = null;
            $selectedOptionText = null;
            $answerText = null;
            $timeSpent = 0;

            if ($studentAnswer) {
                $selectedOptionId = $studentAnswer->selected_option_id;
                $answerText = $studentAnswer->answer_text;
                $isCorrect = $studentAnswer->is_correct;
                $timeSpent = $studentAnswer->time_taken_seconds ?? 0;
                $totalTimeSpent += $timeSpent;

                if ($studentAnswer->selected_option_id) {
                    $selectedOption = $question->options->firstWhere('id', $studentAnswer->selected_option_id);
                    $selectedOptionText = $selectedOption?->option_text;
                }

                if ($isCorrect) {
                    $answerStatus = 'correct';
                    $correctCount++;
                } else {
                    $answerStatus = 'incorrect';
                    $incorrectCount++;
                }
            } else {
                $skippedCount++;
            }

            // Build question data with academic metadata
            $questionData = [
                'question_id' => $questionId,
                'question_number' => $eq->order_number,
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'question_image' => $question->question_image,
                'points' => $eq->points ?? $question->points ?? 1,

                // Student's answer
                'student_answer' => [
                    'selected_option_id' => $selectedOptionId,
                    'selected_option_text' => $selectedOptionText,
                    'answer_text' => $answerText,
                    'is_correct' => $isCorrect,
                    'time_spent_seconds' => $timeSpent,
                    'answer_status' => $answerStatus,
                    'answer_change_count' => $studentAnswer?->answer_change_count ?? 0,
                    'initial_selected_option_id' => $studentAnswer?->initial_selected_option_id,
                    'initial_selected_option_text' => $studentAnswer?->initial_selected_option_id 
                        ? ($question->options->firstWhere('id', $studentAnswer->initial_selected_option_id)?->option_text)
                        : null,
                    'first_answered_at' => $studentAnswer?->first_answered_at,
                    'confidence_level' => $studentAnswer?->confidence_level,
                ],

                // Correct answer (revealed after submission)
                'correct_answer' => [
                    'option_id' => $correctOption?->id,
                    'option_text' => $correctOption?->option_text,
                ],

                // All options for reference
                'options' => $question->options->map(function ($opt) {
                    return [
                        'id' => $opt->id,
                        'text' => $opt->option_text,
                        'is_correct' => $opt->is_correct,
                    ];
                }),

                // Explanation if available
                'explanation' => $question->explanation,

                // Academic context
                'academic_alignment' => [
                    'course_id' => $question->course_id,
                    'course_name' => $question->course?->name,
                    'chapter_id' => $question->chapter_id,
                    'chapter_name' => $question->chapter?->name,
                    'topic_id' => $question->topic_id,
                    'topic_name' => $question->topic?->name ?? $question->topic?->topic_name,
                    'subtopic_id' => $question->sub_topic_id,
                    'subtopic_name' => $question->subTopic?->name,
                ],

                // Question metadata
                'metadata' => [
                    'difficulty' => $question->difficulty,
                    'domain' => $question->domain,
                    'bloom_level' => $question->bloom_level,
                ],
            ];

            $questionReview[] = $questionData;
        }

        // Calculate summary statistics
        $totalQuestions = count($examQuestions);
        $percentage = $totalQuestions > 0 ? round(($correctCount / $totalQuestions) * 100, 2) : 0;
        // Per-answer times are the primary source; when they're absent (older
        // quiz attempts submitted in bulk without time_taken_seconds) fall back
        // to the attempt's wall-clock duration so the metric isn't a bare 0s.
        if ($totalTimeSpent > 0) {
            $averageTimePerQuestion = $totalQuestions > 0 ? round($totalTimeSpent / $totalQuestions, 2) : 0;
        } else {
            $wallClockSeconds = ($attempt->start_time && $attempt->completed_at)
                ? max(0, (int) $attempt->start_time->diffInSeconds($attempt->completed_at))
                : (int) ($attempt->time_taken ?? 0);
            $averageTimePerQuestion = ($totalQuestions > 0 && $wallClockSeconds > 0)
                ? round($wallClockSeconds / $totalQuestions, 2)
                : 0;
        }

        return response()->json([
            'success' => true,
            'data' => [
                // Attempt summary
                'attempt' => [
                    'id' => $attempt->id,
                    'exam_id' => $attempt->exam_id,
                    'exam_title' => $attempt->exam->exam_title,
                    'category' => $attempt->exam->category?->name,
                    // exam_mode_id is NULL on legacy quiz attempts (the quiz
                    // start path didn't stamp it). Resolve a truthful label
                    // instead of rendering an empty mode badge.
                    'mode' => $attempt->examMode?->name ?? ($attempt->source === 'quiz' ? 'gaming' : null),
                    'status' => $attempt->status,
                    'score' => $attempt->score,
                    'total_questions' => $totalQuestions,
                    'correct_answers' => $correctCount,
                    'incorrect_answers' => $incorrectCount,
                    'skipped_answers' => $skippedCount,
                    'time_taken' => $attempt->time_taken,
                    'total_time' => $attempt->exam->total_time,
                    'start_time' => $attempt->start_time,
                'expires_at' => $attempt->expires_at,
                    'end_time' => $attempt->end_time,
                    'completed_at' => $attempt->completed_at,
                ],

                // Performance summary
                'performance' => [
                    'percentage' => $percentage,
                    'correct_count' => $correctCount,
                    'incorrect_count' => $incorrectCount,
                    'skipped_count' => $skippedCount,
                    'total_time_spent_seconds' => $totalTimeSpent,
                    'average_time_per_question' => $averageTimePerQuestion,
                    'passed' => $attempt->getEffectivePassed(),
                    'passing_percentage' => $attempt->getEffectivePassMark(),
                ],

                // Question-by-question review
                'question_review' => $questionReview,

                // Academic breakdown
                'academic_breakdown' => $this->calculateAcademicBreakdown($questionReview),
            ],
        ]);
    }

    /**
     * Calculate academic breakdown from question review.
     */
    private function calculateAcademicBreakdown(array $questionReview): array
    {
        $byCourse = [];
        $byTopic = [];
        $byBloom = [];
        $byDifficulty = [];
        $byDomain = [];

        foreach ($questionReview as $qr) {
            $isCorrect = $qr['student_answer']['is_correct'];
            $courseName = $qr['academic_alignment']['course_name'] ?? 'Unknown';
            $topicName = $qr['academic_alignment']['topic_name'] ?? 'Unknown';
            $bloomLevel = $qr['metadata']['bloom_level'] ?? 'Unknown';
            $difficulty = $qr['metadata']['difficulty'] ?? 'Unknown';
            $domain = $qr['metadata']['domain'] ?? 'Unknown';

            // By course
            if (!isset($byCourse[$courseName])) {
                $byCourse[$courseName] = ['total' => 0, 'correct' => 0];
            }
            $byCourse[$courseName]['total']++;
            if ($isCorrect) $byCourse[$courseName]['correct']++;

            // By topic
            if (!isset($byTopic[$topicName])) {
                $byTopic[$topicName] = ['total' => 0, 'correct' => 0];
            }
            $byTopic[$topicName]['total']++;
            if ($isCorrect) $byTopic[$topicName]['correct']++;

            // By bloom level
            if (!isset($byBloom[$bloomLevel])) {
                $byBloom[$bloomLevel] = ['total' => 0, 'correct' => 0];
            }
            $byBloom[$bloomLevel]['total']++;
            if ($isCorrect) $byBloom[$bloomLevel]['correct']++;

            // By difficulty
            if (!isset($byDifficulty[$difficulty])) {
                $byDifficulty[$difficulty] = ['total' => 0, 'correct' => 0];
            }
            $byDifficulty[$difficulty]['total']++;
            if ($isCorrect) $byDifficulty[$difficulty]['correct']++;

            // By domain
            if (!isset($byDomain[$domain])) {
                $byDomain[$domain] = ['total' => 0, 'correct' => 0];
            }
            $byDomain[$domain]['total']++;
            if ($isCorrect) $byDomain[$domain]['correct']++;
        }

        // Convert to percentage
        $formatBreakdown = function ($data) {
            return array_map(function ($item) {
                return [
                    'total' => $item['total'],
                    'correct' => $item['correct'],
                    'accuracy' => $item['total'] > 0 ? round(($item['correct'] / $item['total']) * 100, 2) : 0,
                ];
            }, $data);
        };

        return [
            'by_course' => $formatBreakdown($byCourse),
            'by_topic' => $formatBreakdown($byTopic),
            'by_bloom_level' => $formatBreakdown($byBloom),
            'by_difficulty' => $formatBreakdown($byDifficulty),
            'by_domain' => $formatBreakdown($byDomain),
        ];
    }

    /**
     * Get comprehensive student performance overview.
     *
     * Aggregates performance across all exam attempts by:
     * - Course
     * - Topic
     * - Bloom level
     * - Difficulty
     * - Knowledge domain
     * - Time trends
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getStudentPerformanceOverview(Request $request)
    {
        $userId = auth()->id();

        // Get all completed attempts for this student
        $attempts = ExamAttempt::where('user_id', $userId)
            ->where('status', 'completed')
            ->with(['exam', 'exam.category', 'examMode']);

        // Optional category scope (slug) — e.g. ?category=quiz limits the whole
        // overview (including recent_activity) to that exam category. 'quiz'
        // also includes the legacy time-limited quiz slugs for backward
        // compatibility, mirroring ExamCategory::isTimeLimitedQuiz().
        $categorySlug = $request->query('category');
        if ($categorySlug) {
            $slugs = $categorySlug === ExamCategory::QUIZ_SLUG
                ? ['quiz', 'daily-quiz', 'weekly-quiz', 'monthly-quiz']
                : [$categorySlug];
            $attempts->whereHas('exam.category', fn ($q) => $q->whereIn('slug', $slugs));
        }

        $attempts = $attempts->get();

        if ($attempts->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'overview' => [
                        'total_attempts' => 0,
                        'total_questions_attempted' => 0,
                        'overall_accuracy' => 0,
                    ],
                    'by_course' => [],
                    'by_topic' => [],
                    'by_bloom_level' => [],
                    'by_difficulty' => [],
                    'recent_activity' => [],
                ],
            ]);
        }

        // Get all student answers with question metadata
        $attemptIds = $attempts->pluck('id')->toArray();
        $allAnswers = StudentAnswer::with([
            'question.course',
            'question.chapter',
            'question.topic',
            'question.subTopic',
        ])->whereIn('attempt_id', $attemptIds)
          ->get();

        // Aggregate by course
        $byCourse = [];
        $byTopic = [];
        $byChapter = [];
        $byBloom = [];
        $byDifficulty = [];
        $byDomain = [];
        $byQuestionType = [];

        $totalCorrect = 0;
        $totalQuestions = 0;
        $totalTimeSpent = 0;
        $totalTimeWithAnswers = 0;
        $totalWallClockSeconds = 0;

        // Completed-attempt level aggregates (pass/fail, by-mode, best/lowest)
        $examsPassed = 0;
        $examsFailed = 0;
        $scores = [];
        $byMode = [];

        foreach ($attempts as $attempt) {
            $score = (float) ($attempt->score ?? 0);
            $passMark = $attempt->getEffectivePassMark();
            $passed = $attempt->getEffectivePassed();
            if ($passed) {
                $examsPassed++;
            } else {
                $examsFailed++;
            }
            $scores[] = $score;

            $modeName = $attempt->examMode?->name ?? ($attempt->source === 'quiz' ? 'gaming' : 'Not Specified');
            if (!isset($byMode[$modeName])) {
                $byMode[$modeName] = [
                    'mode' => $modeName,
                    'attempts' => 0,
                    'score_sum' => 0.0,
                    'questions' => 0,
                    'correct' => 0,
                ];
            }
            $byMode[$modeName]['attempts']++;
            $byMode[$modeName]['score_sum'] += $score;
            $byMode[$modeName]['questions'] += (int) ($attempt->total_questions ?? 0);
            $byMode[$modeName]['correct'] += (int) ($attempt->correct_answers ?? 0);

            // Wall-clock duration per attempt — the fallback time source when
            // per-answer times are missing (bulk-graded quiz attempts).
            if ($attempt->start_time && $attempt->completed_at) {
                $totalWallClockSeconds += max(0, (int) $attempt->start_time->diffInSeconds($attempt->completed_at));
            }
        }

        foreach ($allAnswers as $answer) {
            $question = $answer->question;
            if (!$question) continue;

            $isCorrect = $answer->is_correct;
            $timeSpent = $answer->time_taken_seconds ?? 0;
            $courseName = $question->course?->name ?? 'Not Specified';
            $topicName = $question->topic?->topic_name ?? $question->topic?->name ?? 'Not Specified';
            $chapterName = $question->chapter?->name ?? 'Not Specified';
            $bloomLevel = $question->bloom_level ?? 'Not Specified';
            $difficulty = $question->difficulty ?? 'Not Specified';
            $domain = $question->domain ?? 'Not Specified';
            $questionType = $question->question_type ?? 'unknown';

            $totalQuestions++;
            if ($isCorrect) $totalCorrect++;
            $totalTimeSpent += $timeSpent;
            if ($timeSpent > 0) $totalTimeWithAnswers++;

            // By course
            if (!isset($byCourse[$courseName])) {
                $byCourse[$courseName] = ['total' => 0, 'correct' => 0, 'time_spent' => 0];
            }
            $byCourse[$courseName]['total']++;
            if ($isCorrect) $byCourse[$courseName]['correct']++;
            $byCourse[$courseName]['time_spent'] += $timeSpent;

            // By topic
            $topicKey = $courseName . ' > ' . $topicName;
            if (!isset($byTopic[$topicKey])) {
                $byTopic[$topicKey] = ['total' => 0, 'correct' => 0, 'course' => $courseName, 'topic' => $topicName];
            }
            $byTopic[$topicKey]['total']++;
            if ($isCorrect) $byTopic[$topicKey]['correct']++;

            // By chapter
            $chapterKey = $courseName . ' > ' . $chapterName;
            if (!isset($byChapter[$chapterKey])) {
                $byChapter[$chapterKey] = ['total' => 0, 'correct' => 0, 'course' => $courseName, 'chapter' => $chapterName];
            }
            $byChapter[$chapterKey]['total']++;
            if ($isCorrect) $byChapter[$chapterKey]['correct']++;

            // By bloom level
            if (!isset($byBloom[$bloomLevel])) {
                $byBloom[$bloomLevel] = ['total' => 0, 'correct' => 0];
            }
            $byBloom[$bloomLevel]['total']++;
            if ($isCorrect) $byBloom[$bloomLevel]['correct']++;

            // By difficulty
            if (!isset($byDifficulty[$difficulty])) {
                $byDifficulty[$difficulty] = ['total' => 0, 'correct' => 0];
            }
            $byDifficulty[$difficulty]['total']++;
            if ($isCorrect) $byDifficulty[$difficulty]['correct']++;

            // By domain
            if (!isset($byDomain[$domain])) {
                $byDomain[$domain] = ['total' => 0, 'correct' => 0];
            }
            $byDomain[$domain]['total']++;
            if ($isCorrect) $byDomain[$domain]['correct']++;

            // By question type
            if (!isset($byQuestionType[$questionType])) {
                $byQuestionType[$questionType] = ['total' => 0, 'correct' => 0];
            }
            $byQuestionType[$questionType]['total']++;
            if ($isCorrect) $byQuestionType[$questionType]['correct']++;
        }

        // Format helper
        $formatBreakdown = function ($data, $includeTime = false) {
            return array_map(function ($item) use ($includeTime) {
                $result = [
                    'total' => $item['total'],
                    'correct' => $item['correct'],
                    'incorrect' => $item['total'] - $item['correct'],
                    'accuracy' => $item['total'] > 0 ? round(($item['correct'] / $item['total']) * 100, 2) : 0,
                ];
                if ($includeTime && isset($item['time_spent'])) {
                    $result['avg_time_seconds'] = $item['total'] > 0 ? round($item['time_spent'] / $item['total'], 2) : 0;
                }
                return $result;
            }, $data);
        };

        // Sort by accuracy (descending)
        $sortByAccuracy = function ($data) {
            uasort($data, fn($a, $b) => $b['accuracy'] <=> $a['accuracy']);
            return $data;
        };

        // Calculate mastery levels
        $calculateMastery = function ($accuracy) {
            if ($accuracy >= 90) return 'mastery';
            if ($accuracy >= 75) return 'proficient';
            if ($accuracy >= 50) return 'developing';
            if ($accuracy >= 25) return 'emerging';
            return 'insufficient';
        };

        // Format course breakdown with mastery
        $courseFormatted = $formatBreakdown($byCourse, true);
        foreach ($courseFormatted as &$course) {
            $course['mastery'] = $calculateMastery($course['accuracy']);
        }
        unset($course);

        // Format topic breakdown
        $topicFormatted = array_map(function ($item) use ($calculateMastery) {
            return [
                'course' => $item['course'],
                'topic' => $item['topic'],
                'total' => $item['total'],
                'correct' => $item['correct'],
                'accuracy' => $item['total'] > 0 ? round(($item['correct'] / $item['total']) * 100, 2) : 0,
                'mastery' => $calculateMastery($item['total'] > 0 ? ($item['correct'] / $item['total']) * 100 : 0),
            ];
        }, $byTopic);

        // Sort topics by accuracy
        uasort($topicFormatted, fn($a, $b) => $b['accuracy'] <=> $a['accuracy']);

        // Performance trend (last 10 attempts)
        $recentAttempts = $attempts->sortBy('created_at')->take(10)->map(function ($attempt) {
            return [
                'date' => $attempt->created_at->format('Y-m-d'),
                'exam_title' => $attempt->exam->exam_title,
                'category' => $attempt->exam->category?->name,
                'mode' => $attempt->examMode?->name ?? ($attempt->source === 'quiz' ? 'gaming' : null),
                'score' => $attempt->score,
                'passed' => $attempt->getEffectivePassed(),
                'correct' => $attempt->correct_answers,
                'total' => $attempt->total_questions,
            ];
        })->toArray();

        // Identify weak and strong areas
        $courseAccuracies = array_column($courseFormatted, 'accuracy', null);
        $weakCourses = array_filter($courseFormatted, fn($c) => $c['accuracy'] < 50);
        $strongCourses = array_filter($courseFormatted, fn($c) => $c['accuracy'] >= 75);

        $weakTopics = array_filter($topicFormatted, fn($t) => $t['accuracy'] < 50);
        $strongTopics = array_filter($topicFormatted, fn($t) => $t['accuracy'] >= 75);

        return response()->json([
            'success' => true,
            'data' => [
                // Overall summary
                'overview' => [
                    'total_attempts' => $attempts->count(),
                    'exams_passed' => $examsPassed,
                    'exams_failed' => $examsFailed,
                    'pass_rate' => $attempts->count() > 0 ? round(($examsPassed / $attempts->count()) * 100, 2) : 0,
                    'average_score' => count($scores) > 0 ? round(array_sum($scores) / count($scores), 2) : 0,
                    'best_score' => count($scores) > 0 ? round(max($scores), 2) : 0,
                    'lowest_score' => count($scores) > 0 ? round(min($scores), 2) : 0,
                    'total_questions_attempted' => $totalQuestions,
                    'total_correct' => $totalCorrect,
                    'total_incorrect' => $totalQuestions - $totalCorrect,
                    'overall_accuracy' => $totalQuestions > 0 ? round(($totalCorrect / $totalQuestions) * 100, 2) : 0,
                    // Per-answer times preferred; wall-clock fallback keeps the
                    // metric meaningful for bulk-graded (quiz) attempts.
                    'average_time_per_question' => $totalTimeSpent > 0
                        ? ($totalQuestions > 0 ? round($totalTimeSpent / $totalQuestions, 2) : 0)
                        : ($totalQuestions > 0 && $totalWallClockSeconds > 0 ? round($totalWallClockSeconds / $totalQuestions, 2) : 0),
                    'total_study_time_seconds' => $totalTimeSpent,
                    'mastery' => $calculateMastery($totalQuestions > 0 ? ($totalCorrect / $totalQuestions) * 100 : 0),
                ],

                // Performance by dimension
                'by_course' => $sortByAccuracy($courseFormatted),
                'by_topic' => array_values($topicFormatted),
                'by_bloom_level' => $sortByAccuracy($formatBreakdown($byBloom)),
                'by_difficulty' => $sortByAccuracy($formatBreakdown($byDifficulty)),
                'by_domain' => $sortByAccuracy($formatBreakdown($byDomain)),
                'by_question_type' => $sortByAccuracy($formatBreakdown($byQuestionType)),
                'by_mode' => array_values(array_map(function ($m) {
                    return [
                        'mode' => $m['mode'],
                        'attempts' => $m['attempts'],
                        'avg_score' => $m['attempts'] > 0 ? round($m['score_sum'] / $m['attempts'], 2) : 0,
                        'accuracy' => $m['questions'] > 0 ? round(($m['correct'] / $m['questions']) * 100, 2) : 0,
                    ];
                }, $byMode)),

                // Insights
                'insights' => [
                    'weak_courses' => array_values($weakCourses),
                    'strong_courses' => array_values($strongCourses),
                    'weak_topics' => array_values(array_slice($weakTopics, 0, 10, true)),
                    'strong_topics' => array_values(array_slice($strongTopics, 0, 10, true)),
                ],

                // Recent activity trend
                'recent_activity' => array_values($recentAttempts),

                // Recommendations
                'recommendations' => $this->generateRecommendations($weakCourses, $weakTopics, $byBloom, $byDifficulty),
            ],
        ]);
    }

    /**
     * Generate study recommendations based on performance.
     */
    private function generateRecommendations(array $weakCourses, array $weakTopics, array $byBloom, array $byDifficulty): array
    {
        $recommendations = [];

        // Weak courses recommendations
        foreach (array_slice($weakCourses, 0, 3, true) as $course => $data) {
            $recommendations[] = [
                'type' => 'course',
                'priority' => 'high',
                'message' => "Focus on {$course} - currently at {$data['accuracy']}% accuracy",
                'metric' => $data['accuracy'],
                'target' => 'course',
                'target_name' => $course,
            ];
        }

        // Weak bloom levels
        foreach ($byBloom as $level => $data) {
            if ($level !== 'Unknown' && $level !== 'Unspecified' && $data['total'] > 0) {
                $accuracy = ($data['correct'] / $data['total']) * 100;
                if ($accuracy < 50) {
                    $recommendations[] = [
                        'type' => 'cognitive',
                        'priority' => 'medium',
                        'message' => "Practice more {$level} level questions - currently at " . round($accuracy, 1) . '% accuracy',
                        'metric' => round($accuracy, 2),
                        'target' => 'bloom_level',
                        'target_name' => $level,
                    ];
                }
            }
        }

        // Difficulty recommendations
        foreach ($byDifficulty as $level => $data) {
            if ($level !== 'Unknown' && $level !== 'Unspecified' && $data['total'] > 0) {
                $accuracy = ($data['correct'] / $data['total']) * 100;
                if ($accuracy < 40) {
                    $recommendations[] = [
                        'type' => 'difficulty',
                        'priority' => 'medium',
                        'message' => "Work on {$level} difficulty questions - currently at " . round($accuracy, 1) . '% accuracy',
                        'metric' => round($accuracy, 2),
                        'target' => 'difficulty',
                        'target_name' => $level,
                    ];
                }
            }
        }

        return $recommendations;
    }

    /**
     * Get historical performance trends for a student.
     *
     * Returns month-by-month performance data showing improvement or decline.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getPerformanceTrends(Request $request)
    {
        $userId = auth()->id();

        // Get all completed attempts grouped by month
        $attempts = ExamAttempt::where('user_id', $userId)
            ->where('status', 'completed')
            ->whereNotNull('completed_at');

        // Optional category scope (slug) — same semantics as the overview.
        $categorySlug = $request->query('category');
        if ($categorySlug) {
            $slugs = $categorySlug === ExamCategory::QUIZ_SLUG
                ? ['quiz', 'daily-quiz', 'weekly-quiz', 'monthly-quiz']
                : [$categorySlug];
            $attempts->whereHas('exam.category', fn ($q) => $q->whereIn('slug', $slugs));
        }

        $attempts = $attempts->orderBy('completed_at')->get();

        if ($attempts->isEmpty()) {
            return response()->json([
                'success' => true,
                'data' => [
                    'trends' => [],
                    'summary' => [
                        'improving' => false,
                        'overall_change' => 0,
                    ],
                ],
            ]);
        }

        // Group by month
        $monthlyData = [];
        foreach ($attempts as $attempt) {
            $month = $attempt->completed_at->format('Y-m');
            if (!isset($monthlyData[$month])) {
                $monthlyData[$month] = [
                    'month' => $month,
                    'month_label' => $attempt->completed_at->format('M Y'),
                    'total_attempts' => 0,
                    'total_questions' => 0,
                    'total_correct' => 0,
                    'scores' => [],
                ];
            }
            $monthlyData[$month]['total_attempts']++;
            $monthlyData[$month]['total_questions'] += $attempt->total_questions ?? 0;
            $monthlyData[$month]['total_correct'] += $attempt->correct_answers ?? 0;
            $monthlyData[$month]['scores'][] = $attempt->score ?? 0;
        }

        // Calculate monthly averages
        $trends = array_map(function ($data) {
            $avgScore = count($data['scores']) > 0 
                ? round(array_sum($data['scores']) / count($data['scores']), 2) 
                : 0;
            $accuracy = $data['total_questions'] > 0 
                ? round(($data['total_correct'] / $data['total_questions']) * 100, 2) 
                : 0;

            return [
                'month' => $data['month'],
                'month_label' => $data['month_label'],
                'total_attempts' => $data['total_attempts'],
                'total_questions' => $data['total_questions'],
                'total_correct' => $data['total_correct'],
                'average_score' => $avgScore,
                'accuracy' => $accuracy,
            ];
        }, $monthlyData);

        // Sort by month
        usort($trends, fn($a, $b) => strcmp($a['month'], $b['month']));

        // Calculate improvement trend
        $improving = false;
        $overallChange = 0;
        if (count($trends) >= 2) {
            $firstMonth = $trends[0]['accuracy'];
            $lastMonth = end($trends)['accuracy'];
            $overallChange = round($lastMonth - $firstMonth, 2);
            $improving = $overallChange > 0;
        }

        // Calculate weekly trend (last 4 weeks)
        $weeklyTrends = [];
        $now = now();
        for ($i = 3; $i >= 0; $i--) {
            $weekStart = $now->copy()->subWeeks($i)->startOfWeek();
            $weekEnd = $now->copy()->subWeeks($i)->endOfWeek();

            $weekAttempts = $attempts->filter(function ($attempt) use ($weekStart, $weekEnd) {
                return $attempt->completed_at->between($weekStart, $weekEnd);
            });

            $weekQuestions = $weekAttempts->sum('total_questions');
            $weekCorrect = $weekAttempts->sum('correct_answers');

            $weeklyTrends[] = [
                'week' => $weekStart->format('M d'),
                'week_end' => $weekEnd->format('M d'),
                'total_attempts' => $weekAttempts->count(),
                'accuracy' => $weekQuestions > 0 ? round(($weekCorrect / $weekQuestions) * 100, 2) : 0,
            ];
        }

        // Subject trends (last 3 months by course)
        $recentAttempts = $attempts->filter(fn($a) => $a->completed_at->subMonths(3)->isPast());
        $subjectTrends = [];

        if ($recentAttempts->isNotEmpty()) {
            $attemptIds = $recentAttempts->pluck('id')->toArray();
            $answers = StudentAnswer::with('question.course')
                ->whereIn('attempt_id', $attemptIds)
                ->get();

            $bySubject = [];
            foreach ($answers as $answer) {
                $courseName = $answer->question?->course?->name ?? 'Unknown';
                if (!isset($bySubject[$courseName])) {
                    $bySubject[$courseName] = ['total' => 0, 'correct' => 0];
                }
                $bySubject[$courseName]['total']++;
                if ($answer->is_correct) $bySubject[$courseName]['correct']++;
            }

            foreach ($bySubject as $subject => $data) {
                $subjectTrends[$subject] = [
                    'total' => $data['total'],
                    'correct' => $data['correct'],
                    'accuracy' => $data['total'] > 0 ? round(($data['correct'] / $data['total']) * 100, 2) : 0,
                ];
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'trends' => $trends,
                'weekly_trends' => $weeklyTrends,
                'subject_trends' => $subjectTrends,
                'summary' => [
                    'improving' => $improving,
                    'overall_change' => $overallChange,
                    'total_months' => count($trends),
                    'current_streak' => $this->calculateStreak($trends),
                ],
            ],
        ]);
    }

    /**
     * Attempt list for one month (Y-m) — powers trend drill-down.
     * Same category-scoping semantics as overview/trends.
     */
    public function getAttemptsByMonth(Request $request)
    {
        $request->validate(['month' => ['required', 'date_format:Y-m']]);

        $attempts = ExamAttempt::where('user_id', auth()->id())
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->whereRaw("DATE_FORMAT(completed_at, '%Y-%m') = ?", [$request->query('month')])
            ->with(['exam:id,exam_title,passing_percentage,category_id', 'exam.category:id,name,slug', 'examMode:id,name'])
            ->orderByDesc('completed_at')
            ->get();

        // Optional category scope (slug) — same semantics as the overview.
        $categorySlug = $request->query('category');
        if ($categorySlug) {
            $slugs = $categorySlug === ExamCategory::QUIZ_SLUG
                ? ['quiz', 'daily-quiz', 'weekly-quiz', 'monthly-quiz']
                : [$categorySlug];
            $attempts = $attempts->filter(fn ($a) => in_array($a->exam?->category?->slug, $slugs, true))->values();
        }

        return response()->json([
            'success' => true,
            'data' => [
                'month' => $request->query('month'),
                'total_attempts' => $attempts->count(),
                'attempts' => $attempts->map(fn ($attempt) => [
                    'attempt_id' => $attempt->id,
                    'date' => $attempt->completed_at->format('Y-m-d'),
                    'exam_title' => $attempt->exam->exam_title ?? 'Unknown exam',
                    'category' => $attempt->exam->category?->name,
                    'mode' => $attempt->examMode?->name ?? ($attempt->source === 'quiz' ? 'gaming' : null),
                    'score' => $attempt->score,
                    'passed' => ((float) ($attempt->score ?? 0)) >= (float) ($attempt->exam->passing_percentage ?? 50),
                    'correct' => $attempt->correct_answers,
                    'total' => $attempt->total_questions,
                ]),
            ],
        ]);
    }

    /**
     * Calculate current improvement streak.
     */
    private function calculateStreak(array $trends): int
    {
        if (count($trends) < 2) return 0;

        $streak = 0;
        for ($i = count($trends) - 1; $i > 0; $i--) {
            if ($trends[$i]['accuracy'] >= $trends[$i - 1]['accuracy']) {
                $streak++;
            } else {
                break;
            }
        }

        return $streak;
    }
}
