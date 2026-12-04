<?php

namespace App\Http\Controllers;

use App\Http\Resources\StudentAnswerResource;
use App\Models\StudentAnswer;
use App\Models\UserActivityLog;
use App\Models\User;
use App\Models\Question;
use App\Models\ExamAttempt;
use App\Services\AIAutoFillService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;

class StudentAnswerController extends Controller
{
    protected AIAutoFillService $aiAutoFillService;

    public function __construct(AIAutoFillService $aiAutoFillService)
    {
        $this->aiAutoFillService = $aiAutoFillService;
    }

    /**
     * Submit an answer for an exam question.
     * 
     * In study mode: returns immediate feedback (correct/incorrect, correct answer, explanation)
     * In test mode: returns confirmation only, no feedback until exam is completed
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function submitAnswer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'attempt_id' => 'required|exists:exam_attempts,id',
            'question_id' => 'required|exists:questions,id',
            'selected_option' => 'nullable|string|max:500',
            'answer_text' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Validate that either selected_option or answer_text is provided
        if (!$request->has('selected_option') && !$request->has('answer_text')) {
            return response()->json(['errors' => ['Either selected_option or answer_text is required']], 422);
        }

        // Get the exam attempt to determine the mode
        $attempt = ExamAttempt::with('exam')->findOrFail($request->attempt_id);
        
        // SECURITY: Authorize access to prevent IDOR - ensures user only answers their own exams
        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && $attempt->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized. You can only submit answers for your own exam attempts.'], 403);
        }

        // Get the question with its answer and options
        $question = Question::with('options')->findOrFail($request->question_id);

        // Determine if the answer is correct
        $isCorrect = false;
        $correctAnswer = null;
        $pointsEarned = 0;

        // Check based on question type
        if ($question->question_type === 'true_false' || $question->question_type === 'mcq') {
            // For MCQ and True/False, check against question_options
            $selectedOption = $request->selected_option;
            
            // Find the correct option
            $correctOption = $question->options->where('is_correct', true)->first();
            
            if ($correctOption) {
                $correctAnswer = $correctOption->option_text;
                // Compare selected option with correct option
                $isCorrect = ($selectedOption === $correctOption->option_label || 
                              $selectedOption === $correctOption->option_text ||
                              $selectedOption === (string)$correctOption->id);
            }
        } elseif ($question->question_type === 'blank' || $question->question_type === 'essay') {
            // For blank and essay, check against the answer field
            $correctAnswer = $question->answer;
            $studentAnswer = strtolower(trim($request->answer_text ?? ''));
            $correct = strtolower(trim($question->answer ?? ''));
            
            // For essay, we don't auto-check (needs manual grading)
            if ($question->question_type === 'essay') {
                $isCorrect = null; // Manual grading required
            } else {
                // For blank, do a case-insensitive comparison
                $isCorrect = ($studentAnswer === $correct);
            }
        } elseif ($question->question_type === 'matching') {
            // For matching, check against the answer field (stored as JSON)
            $correctAnswer = $question->answer;
            $studentAnswer = $request->answer_text ?? '';
            $isCorrect = ($studentAnswer === $question->answer);
        }

        // Calculate points with weighted scoring for quiz categories
        $questionPoints = $question->points ?? 1;
        
        // Check if this is a quiz category exam and get weighted points from ExamQuestion pivot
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

        // Create the student answer record
        $studentAnswer = StudentAnswer::create([
            'attempt_id' => $request->attempt_id,
            'question_id' => $request->question_id,
            'selected_option' => $request->selected_option ?? $request->answer_text,
            'is_correct' => $isCorrect,
            'points' => $pointsEarned,
            'answered_at' => now(),
        ]);

        // Log question answered activity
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

        // Return response based on exam mode
        if ($attempt->mode === 'study') {
            // Study mode: return immediate feedback with auto-filled explanation
            $selectedAnswer = $request->selected_option ?? $request->answer_text ?? '';
            $autoFill = $this->aiAutoFillService->getOrGenerateExplanation($question, $selectedAnswer);

            return response()->json([
                'message' => 'Answer submitted successfully',
                'feedback' => [
                    'is_correct' => $isCorrect,
                    'correct_answer' => $correctAnswer,
                    'explanation' => $autoFill['explanation'],
                    'explanation_source' => $autoFill['source'],
                    'points_earned' => $pointsEarned,
                    'total_points' => $questionPoints,
                ],
                'answer' => new StudentAnswerResource($studentAnswer),
            ]);
        } else {
            // Test mode: return confirmation only, no feedback
            return response()->json([
                'message' => 'Answer submitted successfully',
                'answer_id' => $studentAnswer->id,
            ]);
        }
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $studentAnswers = StudentAnswer::with(['question', 'attempt.user'])->orderBy('created_at', 'desc')->paginate(10);
        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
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
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Validate that either selected_option_id or answer_text is provided
        if (!$request->has('selected_option_id') && !$request->has('answer_text')) {
            return response()->json(['errors' => ['Either selected_option_id or answer_text is required']], 422);
        }

        $studentAnswer = StudentAnswer::create($request->all());
        return new StudentAnswerResource($studentAnswer);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $studentAnswer = StudentAnswer::with(['user', 'question', 'attempt'])->findOrFail($id);

        // SECURITY: Authorize access to prevent IDOR
        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && $studentAnswer->attempt->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return new StudentAnswerResource($studentAnswer);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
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
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $studentAnswer = StudentAnswer::findOrFail($id);
        $studentAnswer->update($request->all());
        
        return new StudentAnswerResource($studentAnswer);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $studentAnswer = StudentAnswer::findOrFail($id);
        $studentAnswer->delete();

        return response()->json(['message' => 'Student answer deleted successfully']);
    }

    /**
     * Get answers for a specific user.
     * Note: Uses attempt relationship to get user_id (no direct user_id column)
     *
     * @param  int  $userId
     * @return \Illuminate\Http\Response
     */
    public function getStudentAnswers($userId)
    {
        $validator = Validator::make(['user_id' => $userId], [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // SECURITY: Authorize access to prevent IDOR
        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && (int)$userId !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $studentAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($userId) {
            $query->where('user_id', $userId);
        })
            ->with(['attempt', 'question', 'attempt.user'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Get current authenticated user's answers.
     * Secured endpoint - prevents IDOR vulnerability.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getMyAnswers(Request $request)
    {
        $user = $request->user();
        
        $studentAnswers = StudentAnswer::whereHas('attempt', function ($query) use ($user) {
            $query->where('user_id', $user->id);
        })
            ->with(['question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
            'success' => true,
            'data' => StudentAnswerResource::collection($studentAnswers),
            'message' => 'Your answers retrieved successfully'
        ]);
    }

    /**
     * Get answers for a specific question.
     *
     * @param  int  $questionId
     * @return \Illuminate\Http\Response
     */
    public function getQuestionAnswers($questionId)
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $studentAnswers = StudentAnswer::where('question_id', $questionId)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Get answers for a specific exam attempt.
     *
     * @param  int  $examAttemptId
     * @return \Illuminate\Http\Response
     */
    public function getExamAttemptAnswers($attemptId)
    {
        $validator = Validator::make(['attempt_id' => $attemptId], [
            'attempt_id' => 'required|exists:exam_attempts,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $attempt = ExamAttempt::findOrFail($attemptId);

        // SECURITY: Authorize access to prevent IDOR
        $user = auth()->user();
        if ($user && $user->role()?->first()?->slug === 'student' && $attempt->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $studentAnswers = StudentAnswer::where('attempt_id', $attemptId)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Get correct answers.
     *
     * @return \Illuminate\Http\Response
     */
    public function getCorrectAnswers()
    {
        $studentAnswers = StudentAnswer::where('is_correct', true)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Get incorrect answers.
     *
     * @return \Illuminate\Http\Response
     */
    public function getIncorrectAnswers()
    {
        $studentAnswers = StudentAnswer::where('is_correct', false)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Get answers by confidence level.
     *
     * @param  int  $confidenceLevel
     * @return \Illuminate\Http\Response
     */
    public function getByConfidenceLevel($confidenceLevel)
    {
        $validator = Validator::make(['confidence_level' => $confidenceLevel], [
            'confidence_level' => 'required|integer|min:1|max:5',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $studentAnswers = StudentAnswer::where('confidence_level', $confidenceLevel)
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Get answer statistics.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getStatistics(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $startDate = $request->start_date;
        $endDate = $request->end_date;
        $cacheKey = 'student_answer_stats_' . ($startDate ?? 'all') . '_' . ($endDate ?? 'all');

        return Cache::remember($cacheKey, 600, function () use ($startDate, $endDate) {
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

            return response()->json([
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
            ]);
        });
    }

    /**
     * Get student performance summary.
     * Note: Uses examAttempt relationship to get student_id (no direct student_id column)
     *
     * @param  int  $userId
     * @return \Illuminate\Http\Response
     */
    public function getStudentPerformance($userId)
    {
        $validator = Validator::make(['user_id' => $userId], [
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $user = User::findOrFail($userId);
        
        // Use whereHas to query through examAttempt relationship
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

        return response()->json([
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
        ]);
    }

    /**
     * Get current authenticated user's performance summary.
     * Secured endpoint - prevents IDOR vulnerability.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getMyPerformance(Request $request)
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

        return response()->json([
            'success' => true,
            'data' => [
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
            ],
            'message' => 'Your performance retrieved successfully'
        ]);
    }

    /**
     * Search student answers.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function search(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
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

        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Get answers by date range.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function getByDateRange(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $studentAnswers = StudentAnswer::whereBetween('created_at', [
            $request->start_date,
            $request->end_date . ' 23:59:59'
        ])
            ->with(['user', 'question', 'attempt'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return StudentAnswerResource::collection($studentAnswers);
    }

    /**
     * Get dashboard overview.
     *
     * @return \Illuminate\Http\Response
     */
    public function getDashboardOverview()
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

        return response()->json([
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
        ]);
    }

    /**
     * Get performance grade based on accuracy.
     *
     * @param  float  $accuracyRate
     * @return string
     */
    private function getPerformanceGrade($accuracyRate)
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
     *
     * @param  int  $seconds
     * @return string
     */
    private function formatDuration($seconds)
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
