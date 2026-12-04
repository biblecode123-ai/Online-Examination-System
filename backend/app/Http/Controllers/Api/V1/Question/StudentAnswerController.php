<?php

namespace App\Http\Controllers\Api\V1\Question;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\StudentAnswerResource;
use App\Models\StudentAnswer;
use App\Models\UserActivityLog;
use App\Models\User;
use App\Models\Question;
use App\Models\ExamAttempt;
use App\Services\AIAutoFillService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;

class StudentAnswerController extends BaseController
{
    protected AIAutoFillService $aiAutoFillService;

    public function __construct(AIAutoFillService $aiAutoFillService)
    {
        $this->aiAutoFillService = $aiAutoFillService;
    }

    /**
     * Submit an answer for an exam question.
     */
    public function submitAnswer(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'attempt_id' => 'required|exists:exam_attempts,id',
            'question_id' => 'required|exists:questions,id',
            'selected_option' => 'nullable|string|max:500',
            'selected_option_id' => 'nullable|integer',
            'answer_text' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        if (!$request->has('selected_option') && !$request->has('answer_text') && !$request->has('selected_option_id')) {
            return $this->validationErrorResponse(['Either selected_option_id, selected_option or answer_text is required']);
        }

        try {
            $attempt = ExamAttempt::with('exam')->findOrFail($request->attempt_id);
        } catch (\Exception $e) {
            return $this->notFoundResponse('Exam attempt not found');
        }

        $user = auth()->user();
        if ($attempt->user_id !== $user->id) {
            return $this->forbiddenResponse('Unauthorized. You can only submit answers for your own exam attempts.');
        }

        // SECURITY: no answers after the attempt is finished or expired.
        if ($attempt->status === 'completed') {
            return $this->errorResponse('This attempt is already completed.', 422);
        }
        if ($attempt->hasTimeExpired()) {
            return $this->errorResponse('The time limit for this attempt has expired.', 422);
        }

        try {
            $question = Question::with('options')->findOrFail($request->question_id);
        } catch (\Exception $e) {
            return $this->notFoundResponse('Question not found');
        }

        // SECURITY: the answered question must belong to the attempt's exam.
        $belongsToExam = \App\Models\ExamQuestion::where('exam_id', $attempt->exam_id)
            ->where('question_id', $question->id)
            ->exists();
        if (! $belongsToExam) {
            return $this->errorResponse('This question is not part of the attempt\'s exam.', 422);
        }

        // ACCESS: a capped attempt (non-Premium student on a Premium exam in
        // an eligible department) may only answer the questions inside its
        // allowed subset — question 11+ stays locked even for a hand-crafted
        // POST, so a locked question can never be reached directly.
        $attemptAllowedIds = $attempt->access_question_ids;
        if (! empty($attemptAllowedIds) && is_array($attemptAllowedIds)
            && ! in_array((int) $question->id, array_map('intval', $attemptAllowedIds), true)) {
            return $this->errorResponse('This question is locked for your current attempt.', 403);
        }

        $isCorrect = false;
        $correctAnswer = null;
        $pointsEarned = 0;

        // The SPA study flow sends the chosen option's REAL id
        // (selected_option_id); older clients send a label/text via
        // selected_option or answer_text. Accept both shapes and grade
        // choice questions from the resolved option row. Includes the
        // 'multiple_choice' type the CMS actually stores.
        $selectedOptionId = $request->input('selected_option_id');
        $rawChoice = $request->input('selected_option') ?? $request->input('answer_text');
        $chosenOption = null;

        if (in_array($question->question_type, ['multiple_choice', 'mcq', 'true_false'], true)) {
            $correctOption = $question->options->where('is_correct', true)->first();

            if ($correctOption) {
                $correctAnswer = $correctOption->option_text;
            }

            if ($selectedOptionId) {
                $chosenOption = $question->options->firstWhere('id', (int) $selectedOptionId);
            } elseif ($rawChoice !== null && $rawChoice !== '') {
                $chosenOption = $question->options->first(function ($option) use ($rawChoice) {
                    return (string) $option->option_text === (string) $rawChoice
                        || (string) ($option->option_label ?? '') === (string) $rawChoice;
                });
            }

            // An id/text that matches no option of THIS question grades
            // incorrect gracefully rather than erroring.
            $isCorrect = $chosenOption !== null && (bool) $chosenOption->is_correct;
            $selectedOptionId = $chosenOption?->id;
            $selectedOption = $chosenOption?->option_text;
        } elseif ($question->question_type === 'blank' || $question->question_type === 'essay') {
            $correctAnswer = $question->answer;
            $studentAnswer = strtolower(trim($request->answer_text ?? ''));
            $correct = strtolower(trim($question->answer ?? ''));
            
            if ($question->question_type === 'essay') {
                $isCorrect = null;
            } else {
                $isCorrect = ($studentAnswer === $correct);
            }
        } elseif ($question->question_type === 'matching') {
            $correctAnswer = $question->answer;
            $studentAnswer = $request->answer_text ?? '';
            $isCorrect = ($studentAnswer === $question->answer);
        }

        $questionPoints = $question->points ?? 1;
        
        $isQuizCategory = $attempt->exam && $attempt->exam->category && 
            in_array($attempt->exam->category->slug, ['daily-quiz', 'weekly-quiz', 'monthly-quiz', 'quiz']);
        
        if ($isQuizCategory) {
            $examQuestion = \App\Models\ExamQuestion::where('exam_id', $attempt->exam_id)
                ->where('question_id', $request->question_id)
                ->first();
            $questionPoints = $examQuestion?->points ?? $questionPoints;
        }
        
        if ($isCorrect === true) {
            $pointsEarned = $questionPoints;
        }

        $studentAnswer = StudentAnswer::create([
            'attempt_id' => $request->attempt_id,
            'question_id' => $request->question_id,
            // Persist what the student actually chose, in both shapes, so the
            // study review and the option statistics stay coherent.
            'selected_option' => $request->selected_option ?? $request->answer_text,
            'selected_option_id' => $selectedOptionId,
            'is_correct' => $isCorrect,
            'points' => $pointsEarned,
            'answered_at' => now(),
        ]);

        UserActivityLog::create([
            'user_id' => $attempt->user_id,
            'activity_type' => 'question_answered',
            'description' => 'Answered question: ' . substr($question->question_text, 0, 50) . '...',
            'reference_id' => $studentAnswer->id,
            'metadata' => [
                'is_correct' => $isCorrect,
                'points_earned' => $pointsEarned,
                'question_type' => $question->question_type,
                'exam_mode' => $attempt->mode,
            ],
        ]);

        if ($attempt->mode === 'study') {
            $selectedAnswer = $request->selected_option ?? $request->answer_text ?? '';
            $autoFill = $this->aiAutoFillService->getOrGenerateExplanation($question, $selectedAnswer);

            return $this->successResponse([
                'feedback' => [
                    'is_correct' => $isCorrect,
                    'correct_answer' => $correctAnswer,
                    'explanation' => $autoFill['explanation'],
                    'explanation_source' => $autoFill['source'],
                    'points_earned' => $pointsEarned,
                    'total_points' => $questionPoints,
                ],
                'answer' => new StudentAnswerResource($studentAnswer),
            ], 'Answer submitted successfully');
        } else {
            return $this->successResponse([
                'answer_id' => $studentAnswer->id,
            ], 'Answer submitted successfully');
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index(): JsonResponse
    {
        $studentAnswers = StudentAnswer::with(['question', 'attempt.user'])->orderBy('created_at', 'desc')->paginate(10);
        return $this->paginatedResponse($studentAnswers, 'Student answers retrieved successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'question_id' => 'required|exists:questions,id',
            'attempt_id' => 'nullable|exists:exam_attempts,id',
            'selected_option_id' => 'nullable|exists:question_options,id',
            'answer_text' => 'nullable|string|max:1000',
            'is_correct' => 'nullable|boolean',
            'time_taken_seconds' => 'nullable|integer|min:0',
            'confidence_level' => 'nullable|integer|min:1|max:5',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        if (!$request->has('selected_option_id') && !$request->has('answer_text')) {
            return $this->validationErrorResponse(['Either selected_option_id or answer_text is required']);
        }

        $studentAnswer = StudentAnswer::create($request->all());
        return $this->createdResponse(new StudentAnswerResource($studentAnswer), 'Student answer created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show($id): JsonResponse
    {
        try {
            $studentAnswer = StudentAnswer::with(['user', 'question', 'attempt'])->findOrFail($id);

            $user = auth()->user();
            if ($user && $user->role()?->first()?->slug === 'student' && $studentAnswer->attempt->user_id !== $user->id) {
                return $this->forbiddenResponse('Unauthorized');
            }

            return $this->successResponse(new StudentAnswerResource($studentAnswer), 'Student answer retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Student answer not found');
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'selected_option_id' => 'nullable|exists:question_options,id',
            'answer_text' => 'nullable|string|max:1000',
            'is_correct' => 'nullable|boolean',
            'time_taken_seconds' => 'nullable|integer|min:0',
            'confidence_level' => 'nullable|integer|min:1|max:5',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $studentAnswer = StudentAnswer::findOrFail($id);
            $studentAnswer->update($request->all());
            return $this->successResponse(new StudentAnswerResource($studentAnswer), 'Student answer updated successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Student answer not found');
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): JsonResponse
    {
        try {
            $studentAnswer = StudentAnswer::findOrFail($id);
            $studentAnswer->delete();
            return $this->noContentResponse('Student answer deleted successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Student answer not found');
        }
    }

    /**
     * Get answers for a specific user.
     */
    public function getStudentAnswers($userId): JsonResponse
    {
        $validator = Validator::make(['user_id' => $userId], [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && (int)$userId !== $user->id) {
            return $this->forbiddenResponse('Unauthorized');
        }

        $studentAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })
            ->with(['attempt', 'question', 'attempt.user'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Student answers retrieved successfully');
    }

    /**
     * Get current authenticated user's answers.
     */
    public function getMyAnswers(Request $request): JsonResponse
    {
        $user = $request->user();
        
        $studentAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })
            ->with(['question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Your answers retrieved successfully');
    }

    /**
     * Get answers for a specific question.
     */
    public function getQuestionAnswers($questionId): JsonResponse
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $studentAnswers = StudentAnswer::where('question_id', $questionId)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Question answers retrieved successfully');
    }

    /**
     * Get answers for a specific exam attempt.
     */
    public function getExamAttemptAnswers($attemptId): JsonResponse
    {
        $validator = Validator::make(['attempt_id' => $attemptId], [
            'attempt_id' => 'required|exists:exam_attempts,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $attempt = ExamAttempt::findOrFail($attemptId);
        } catch (\Exception $e) {
            return $this->notFoundResponse('Exam attempt not found');
        }

        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && $attempt->user_id !== $user->id) {
            return $this->forbiddenResponse('Unauthorized');
        }

        $studentAnswers = StudentAnswer::where('attempt_id', $attemptId)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Exam attempt answers retrieved successfully');
    }

    /**
     * Get correct answers.
     */
    public function getCorrectAnswers(): JsonResponse
    {
        $studentAnswers = StudentAnswer::where('is_correct', true)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Correct answers retrieved successfully');
    }

    /**
     * Get incorrect answers.
     */
    public function getIncorrectAnswers(): JsonResponse
    {
        $studentAnswers = StudentAnswer::where('is_correct', false)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Incorrect answers retrieved successfully');
    }

    /**
     * Get answers by confidence level.
     */
    public function getByConfidenceLevel($confidenceLevel): JsonResponse
    {
        $validator = Validator::make(['confidence_level' => $confidenceLevel], [
            'confidence_level' => 'required|integer|min:1|max:5',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $studentAnswers = StudentAnswer::where('confidence_level', $confidenceLevel)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Answers retrieved successfully');
    }

    /**
     * Get answer statistics.
     */
    public function getStatistics(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $startDate = $request->start_date;
        $endDate = $request->end_date;
        $cacheKey = 'student_answer_stats_' . ($startDate ?? 'all') . '_' . ($endDate ?? 'all');

        $result = Cache::remember($cacheKey, 600, function () use ($startDate, $endDate) {
            $query = StudentAnswer::query();

            if ($startDate) {
                $query->where('created_at', '>=', $startDate);
            }

            if ($endDate) {
                $query->where('created_at', '<=', $endDate . ' 23:59:59');
            }

            $totalAnswers = $query->count();
            $correctAnswers = (clone $query)->where('is_correct', true)->count();
            $incorrectAnswers = (clone $query)->where('is_correct', false)->count();
            $accuracyRate = $totalAnswers > 0 ? round(($correctAnswers / $totalAnswers) * 100, 2) : 0;

            $answersByConfidence = (clone $query)->select('confidence_level')
                ->selectRaw('COUNT(*) as count')
                ->groupBy('confidence_level')
                ->paginate(10); // eager:ok

            $answersByUser = (clone $query)->select('user_id')
                ->selectRaw('COUNT(*) as count')
                ->with(['attempt.user:id,name'])
                ->groupBy('user_id')
                ->limit(10)
                ->paginate(10);

            $averageTimeTaken = (clone $query)->whereNotNull('time_taken_seconds')->avg('time_taken_seconds');
            $averageConfidence = (clone $query)->whereNotNull('confidence_level')->avg('confidence_level');

            return [
                'total_answers' => $totalAnswers,
                'correct_answers' => $correctAnswers,
                'incorrect_answers' => $incorrectAnswers,
                'accuracy_rate' => $accuracyRate,
                'answers_by_confidence' => $answersByConfidence,
                'top_users_by_answers' => $answersByUser,
                'performance_metrics' => [
                    'average_time_taken_seconds' => round($averageTimeTaken, 2),
                    'average_confidence_level' => round($averageConfidence, 2),
                    'average_time_formatted' => $this->formatDuration($averageTimeTaken),
                ],
            ];
        });

        return $this->successResponse($result, 'Statistics retrieved successfully');
    }

    /**
     * Get student performance summary.
     */
    public function getStudentPerformance($userId): JsonResponse
    {
        $validator = Validator::make(['user_id' => $userId], [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $user = User::findOrFail($userId);
        } catch (\Exception $e) {
            return $this->notFoundResponse('User not found');
        }
        
        $totalAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })->count();
        
        $correctAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })->where('is_correct', true)->count();
        
        $incorrectAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })->where('is_correct', false)->count();
        
        $accuracyRate = $totalAnswers > 0 ? round(($correctAnswers / $totalAnswers) * 100, 2) : 0;

        $answersByConfidence = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })
            ->select('confidence_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('confidence_level')
            ->paginate(10); // eager:ok

        $recentAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })
            ->with(['question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->paginate(10);

        $averageTimeTaken = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })
            ->whereNotNull('time_taken_seconds')
            ->avg('time_taken_seconds');

        $averageConfidence = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })
            ->whereNotNull('confidence_level')
            ->avg('confidence_level');

        return $this->successResponse([
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'performance_summary' => [
                'total_answers' => $totalAnswers,
                'correct_answers' => $correctAnswers,
                'incorrect_answers' => $incorrectAnswers,
                'accuracy_rate' => $accuracyRate,
                'performance_grade' => $this->getPerformanceGrade($accuracyRate),
            ],
            'confidence_distribution' => $answersByConfidence,
            'performance_metrics' => [
                'average_time_taken_seconds' => round($averageTimeTaken, 2),
                'average_confidence_level' => round($averageConfidence, 2),
                'average_time_formatted' => $this->formatDuration($averageTimeTaken),
            ],
            'recent_answers' => StudentAnswerResource::collection($recentAnswers),
        ], 'Student performance retrieved successfully');
    }

    /**
     * Get current authenticated user's performance summary.
     */
    public function getMyPerformance(Request $request): JsonResponse
    {
        $user = $request->user();
        
        $totalAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })->count();
        
        $correctAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })->where('is_correct', true)->count();
        
        $incorrectAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })->where('is_correct', false)->count();
        
        $accuracyRate = $totalAnswers > 0 ? round(($correctAnswers / $totalAnswers) * 100, 2) : 0;

        $answersByConfidence = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })
            ->select('confidence_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('confidence_level')
            ->paginate(10); // eager:ok

        $recentAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })
            ->with(['question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->paginate(10);

        $averageTimeTaken = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })
            ->whereNotNull('time_taken_seconds')
            ->avg('time_taken_seconds');

        $averageConfidence = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })
            ->whereNotNull('confidence_level')
            ->avg('confidence_level');

        return $this->successResponse([
            'performance_summary' => [
                'total_answers' => $totalAnswers,
                'correct_answers' => $correctAnswers,
                'incorrect_answers' => $incorrectAnswers,
                'accuracy_rate' => $accuracyRate,
                'performance_grade' => $this->getPerformanceGrade($accuracyRate),
            ],
            'confidence_distribution' => $answersByConfidence,
            'performance_metrics' => [
                'average_time_taken_seconds' => round($averageTimeTaken, 2),
                'average_confidence_level' => round($averageConfidence, 2),
                'average_time_formatted' => $this->formatDuration($averageTimeTaken),
            ],
            'recent_answers' => StudentAnswerResource::collection($recentAnswers),
        ], 'Your performance retrieved successfully');
    }

    /**
     * Search student answers.
     */
    public function search(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $studentAnswers = StudentAnswer::whereHas('attempt.user', function ($query) use ($request) {
                $query->where('name', 'like', '%' . $request->query . '%')
                    ->orWhere('email', 'like', '%' . $request->query . '%');
            })
            ->orWhereHas('question', function ($query) use ($request) {
                $query->where('question_text', 'like', '%' . $request->query . '%');
            })
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Search results retrieved successfully');
    }

    /**
     * Get answers by date range.
     */
    public function getByDateRange(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $studentAnswers = StudentAnswer::whereBetween('created_at', [
            $request->start_date,
            $request->end_date . ' 23:59:59'
        ])
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($studentAnswers, 'Answers retrieved successfully');
    }

    /**
     * Get dashboard overview.
     */
    public function getDashboardOverview(): JsonResponse
    {
        $totalAnswers = StudentAnswer::count();
        $todayAnswers = StudentAnswer::whereDate('created_at', today())->count();
        $correctAnswers = StudentAnswer::where('is_correct', true)->count();
        $incorrectAnswers = StudentAnswer::where('is_correct', false)->count();
        $overallAccuracyRate = $totalAnswers > 0 ? round(($correctAnswers / $totalAnswers) * 100, 2) : 0;

        $answersByConfidence = StudentAnswer::select('confidence_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('confidence_level')
            ->paginate(10); // eager:ok

        $recentAnswers = StudentAnswer::with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->paginate(10);

        $activeUsersToday = StudentAnswer::whereDate('created_at', today())
            ->whereHas('attempt', function($query) {
                $query->whereNotNull('user_id');
            })
            ->count();

        return $this->successResponse([
            'overview' => [
                'total_answers' => $totalAnswers,
                'today_answers' => $todayAnswers,
                'correct_answers' => $correctAnswers,
                'incorrect_answers' => $incorrectAnswers,
                'overall_accuracy_rate' => $overallAccuracyRate,
                'active_users_today' => $activeUsersToday,
            ],
            'confidence_distribution' => $answersByConfidence,
            'recent_answers' => StudentAnswerResource::collection($recentAnswers),
        ], 'Dashboard overview retrieved successfully');
    }

    /**
     * Get performance grade based on accuracy.
     */
    private function getPerformanceGrade($accuracyRate): string
    {
        if ($accuracyRate >= 95) return 'A+';
        if ($accuracyRate >= 90) return 'A';
        if ($accuracyRate >= 85) return 'B+';
        if ($accuracyRate >= 80) return 'B';
        if ($accuracyRate >= 75) return 'C+';
        if ($accuracyRate >= 70) return 'C';
        if ($accuracyRate >= 65) return 'D+';
        if ($accuracyRate >= 60) return 'D';
        return 'F';
    }

    /**
     * Format duration in human readable format.
     */
    private function formatDuration($seconds): string
    {
        if (!$seconds) {
            return '0s';
        }

        if ($seconds < 60) {
            return round($seconds) . 's';
        } elseif ($seconds < 3600) {
            $minutes = floor($seconds / 60);
            $remainingSeconds = $seconds % 60;
            return $minutes . 'm ' . round($remainingSeconds) . 's';
        } else {
            $hours = floor($seconds / 3600);
            $minutes = floor(($seconds % 3600) / 60);
            return $hours . 'h ' . $minutes . 'm';
        }
    }
}