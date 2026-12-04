<?php

namespace App\Http\Controllers;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamAttempt;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ExamSubmissionService;
use App\Services\Exam\ExamAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PublicExamController extends Controller
{
    /**
     * Determine the question limit based on user type and feature settings.
     *
     * @param  User|null  $user
     * @return int
     */
    /**
     * Determine the exam attempt limit per day based on user type and feature settings.
     *
     * @param  User|null  $user
     * @return int
     */
    private function getExamAttemptLimit($user)
    {
        if ($user === null) {
            return SystemSetting::getGuestExamLimitPerDay();
        }
        if ($user->subscriptions()->where('status', 'active')->exists()) {
            return -1; // Premium user — unlimited
        }

        return SystemSetting::getNonPremiumExamLimitPerDay();
    }

    /**
     * Check if user has exceeded their daily exam attempt limit.
     *
     * @param  User|null  $user
     * @return bool
     */
    private function hasExceededDailyLimit($user)
    {
        $limit = $this->getExamAttemptLimit($user);

        if ($limit === -1) {
            return false; // No limit for premium users
        }

        $todayAttempts = ExamAttempt::whereDate('start_time', today());

        if ($user !== null) {
            $todayAttempts->where('user_id', $user->id);
        } else {
            // For guests, use proper session token instead of IP address
            $sessionId = session()->getId() ?? Str::random(40);
            $todayAttempts->where('session_id', $sessionId);
        }

        return $todayAttempts->count() >= $limit;
    }

    /**
     * Get remaining exam attempts for today.
     *
     * @param  User|null  $user
     * @return int
     */
    private function getRemainingAttempts($user)
    {
        $limit = $this->getExamAttemptLimit($user);

        if ($limit === -1) {
            return -1; // Unlimited
        }

        $todayAttempts = ExamAttempt::whereDate('start_time', today());

        if ($user !== null) {
            $todayAttempts->where('user_id', $user->id);
        } else {
            // For guests, use proper session token instead of IP address
            $sessionId = session()->getId() ?? Str::random(40);
            $todayAttempts->where('session_id', $sessionId);
        }

        return max(0, $limit - $todayAttempts->count());
    }

    /**
     * Display a listing of available exams (public endpoint).
     */
    public function index(Request $request): \Illuminate\Http\JsonResponse
    {
        $user = $request->user();
        $isPremium = $user && $user->subscriptions()->where('status', 'active')->exists();
        $categorySlug = $request->query('category');

        $query = Exam::with(['category', 'createdBy'])
            ->withCount(['questions as total_questions_count', 'questions as questions_count'])
            ->orderBy('created_at', 'desc');

        // Search by title
        if ($request->has('query')) {
            $search = $request->query('query');
            $query->where('exam_title', 'like', "%{$search}%");
        }

        // Filter by category if slug provided
        if ($categorySlug) {
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug);
            });
        }

        // If not premium, hide quiz/daily-quiz category exams from the main list
        if (! $isPremium) {
            $query->whereHas('category', function ($q) {
                $q->whereNotIn('slug', ['quiz', 'daily-quiz']);
            });
        }

        $exams = $query->paginate(12);

        return response()->json([
            'data' => collect($exams->items())->map(function ($exam) {
                return [
                    'id' => $exam->id,
                    'exam_title' => $exam->exam_title,
                    'total_time' => $exam->total_time,
                    'category' => $exam->category ? [
                        'id' => $exam->category->id,
                        'category_name' => $exam->category->name,
                        'slug' => $exam->category->slug,
                    ] : null,
                    'questions_count' => $exam->total_questions_count,
                    'created_at' => $exam->created_at,
                ];
            }),
            'exams' => $exams->items(), // Backward compatibility
            'pagination' => [
                'current_page' => $exams->currentPage(),
                'last_page' => $exams->lastPage(),
                'per_page' => $exams->perPage(),
                'total' => $exams->total(),
            ],
        ]);
    }

    /**
     * Display the specified exam (public endpoint).
     *
     * @param  int  $id
     */
    public function show($id): \Illuminate\Http\JsonResponse
    {
        // Validate input parameter
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|integer|min:1',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid exam ID provided',
                'errors' => $validator->errors(),
            ], 400);
        }

        $exam = Exam::with(['category', 'createdBy'])
            ->withCount(['questions as total_questions_count', 'questions as questions_count'])
            ->findOrFail($id);

        return response()->json([
            'id' => $exam->id,
            'exam_title' => $exam->exam_title,
            'total_time' => $exam->total_time,
            'category' => $exam->category ? [
                'id' => $exam->category->id,
                'category_name' => $exam->category->name,
                'slug' => $exam->category->slug,
            ] : null,
            'questions_count' => $exam->total_questions_count,
            'created_at' => $exam->created_at,
        ]);
    }

    /**
     * Get exam questions with limit enforcement (public endpoint).
     *
     * @param  int  $id
     */
    public function getQuestions(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        try {
            $user = $request->user();

            $exam = Exam::with('category')->find($id);

            if (! $exam) {
                return response()->json([
                    'success' => false,
                    'message' => 'Exam not found',
                    'error' => 'The exam with ID '.$id.' does not exist',
                ], 404);
            }

            $isQuiz = $exam->category && in_array($exam->category->slug, ['quiz', 'daily-quiz']);

            if ($exam->isGaming() || $isQuiz) {
                if (! $user) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Login required',
                        'error' => ($isQuiz ? 'Quiz' : 'Gaming').' exams require authentication. Please log in to continue.',
                        'code' => ($isQuiz ? 'QUIZ' : 'GAMING').'_REQUIRES_LOGIN',
                        'require_login' => true,
                    ], 401);
                }
                $isPremium = $user->subscriptions()->where('status', 'active')->exists();
                if (! $isPremium) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Premium required',
                        'error' => ($isQuiz ? 'Quiz' : 'Gaming').' exams require a premium subscription. Please upgrade to access.',
                        'code' => ($isQuiz ? 'QUIZ' : 'GAMING').'_REQUIRES_PREMIUM',
                        'require_premium' => true,
                    ], 403);
                }
            }

            if ($this->hasExceededDailyLimit($user)) {
                $limit = $this->getExamAttemptLimit($user);

                return response()->json([
                    'success' => false,
                    'message' => 'Daily exam attempt limit exceeded',
                    'limit' => $limit,
                    'remaining_attempts' => 0,
                ], 403);
            }

            // ── ACCESS: guest 10-question budget / department / premium ──
            // Same decision as the versioned endpoint: guests may open at
            // most their remaining TOTAL budget, a non-Premium student only
            // the first questions of a Premium exam in an eligible
            // department, other departments are refused outright. Locked
            // questions are never read, so they cannot leak answers either.
            $decision = ExamAccessService::decide($request, $exam);

            if (! $decision->allowed) {
                return response()->json($decision->denialPayload(), 403);
            }

            $orderedIds = ExamAccessService::orderedQuestionIds($exam);
            $allowedIds = ExamAccessService::restrict($decision, $orderedIds);
            $totalQuestions = count($orderedIds);

            // Use pivot table for question links and ordering
            $pivotCount = \DB::table('exam_questions')->where('exam_id', $id)->count();

            $query = \App\Models\Question::with(['options', 'topic', 'passage']);

            if ($pivotCount > 0) {
                // Use pivot table for ordering and links
                $query->join('exam_questions', 'questions.id', '=', 'exam_questions.question_id')
                    ->where('exam_questions.exam_id', $id)
                    ->select('questions.*', 'exam_questions.order_number', 'exam_questions.points')
                    ->orderBy('exam_questions.order_number', 'asc');
            } else {
                $query->select('questions.*')
                    ->addSelect(\DB::raw('ROW_NUMBER() OVER(ORDER BY id ASC) as order_number'))
                    ->addSelect(\DB::raw('1 as points'))
                    ->orderBy('questions.id');
            }

            $query->whereIn('questions.id', $allowedIds);

            $limitedQuestions = $query->get();
            $position = array_flip($allowedIds);
            $limitedQuestions = $limitedQuestions
                ->sortBy(fn ($question) => $position[$question->id] ?? PHP_INT_MAX)
                ->values();

            if (count($allowedIds) < $totalQuestions) {
                return response()->json([
                    'success' => true,
                    'data' => [
                        'exam' => [
                            'id' => $exam->id,
                            'exam_title' => $exam->exam_title,
                            'total_time' => $exam->total_time,
                        ],
                        'questions' => $limitedQuestions->map(function ($question) use ($request) {
                            return [
                                'id' => $question->id,
                                'order_number' => $question->order_number,
                                'points' => $question->points,
                                'question' => [
                                    'id' => $question->id,
                                    'question_text' => $question->question_text,
                                    'question_type' => $question->question_type,
                                    'explanation' => $question->explanation,
                                    'answer' => $question->answer, // Add answer field for evaluation fallback
                                    'topic' => $question->topic ? [
                                        'id' => $question->topic->id,
                                        'topic_name' => $question->topic->topic_name,
                                    ] : null,
                                    'passage' => $question->passage ? [
                                        'id' => $question->passage->id,
                                        'title' => $question->passage->title,
                                        'content' => $question->passage->content,
                                    ] : null,
                                    'options' => $question->options->map(function ($option) use ($request) {
                                        $data = [
                                            'id' => $option->id,
                                            'option_text' => $option->option_text,
                                        ];
                                        if ($request->get('mode') === 'study') {
                                            $data['is_correct'] = (bool)$option->is_correct;
                                        }
                                        return $data;
                                    }),
                                ],
                            ];
                        }),
                        'limit_info' => ExamAccessService::limitInfo($decision, $allowedIds, $totalQuestions),
                        'remaining_attempts' => $this->getRemainingAttempts($user),
                    ],
                ], 200);
            }

            // Fetch via pivot relationship first (many-to-many)
            $questions = $exam->questions()
                ->with(['options', 'topic', 'passage'])
                ->whereIn('questions.id', $allowedIds)
                ->orderByPivot('order_number')
                ->get()
                ->sortBy(fn ($question) => $position[$question->id] ?? PHP_INT_MAX)
                ->values();

            $usedPivot = true;

            return response()->json([
                'success' => true,
                'data' => [
                    'exam' => [
                        'id' => $exam->id,
                        'exam_title' => $exam->exam_title,
                        'total_time' => $exam->total_time,
                    ],
                    'questions' => $questions->values()->map(function ($question, $index) use ($request, $usedPivot) {
                        return [
                            'id' => $question->id,
                            'order_number' => $usedPivot ? $question->pivot->order_number : ($index + 1),
                            'points' => $usedPivot ? $question->pivot->points : 1,
                            'question' => [
                                'id' => $question->id,
                                'question_text' => $question->question_text,
                                'question_type' => $question->question_type,
                                'explanation' => $question->explanation,
                                'answer' => $question->answer,
                                'topic' => $question->topic ? [
                                    'id' => $question->topic->id,
                                    'topic_name' => $question->topic->topic_name,
                                ] : null,
                                'passage' => $question->passage ? [
                                    'id' => $question->passage->id,
                                    'title' => $question->passage->title,
                                    'content' => $question->passage->content,
                                ] : null,
                                'options' => $question->options->map(function ($option) use ($request) {
                                    $data = [
                                        'id' => $option->id,
                                        'option_text' => $option->option_text,
                                    ];
                                    if ($request->get('mode') === 'study') {
                                        $data['is_correct'] = (bool) $option->is_correct;
                                    }
                                    return $data;
                                })->all(),
                            ],
                        ];
                    })->all(),
                    'limit_info' => ExamAccessService::limitInfo($decision, $allowedIds, $totalQuestions),
                    'remaining_attempts' => $this->getRemainingAttempts($user),
                ],
            ], 200);
        } catch (\Exception $e) {
            Log::error('Error fetching exam questions: '.$e->getMessage(), [
                'exam_id' => $id,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Failed to fetch exam questions',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }

    /**
     * Start a guest exam attempt (public endpoint).
     *
     * @param  int  $id
     */
    public function startAttempt(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        // Get user if authenticated
        $user = $request->user();

        // Load exam first to check type
        $exam = Exam::with('category')->findOrFail($id);

        $isQuiz = $exam->category && in_array($exam->category->slug, ['quiz', 'daily-quiz']);

        // Gaming and Quiz exams require authentication and a premium subscription
        if ($exam->isGaming() || $isQuiz) {
            if (! $user) {
                return response()->json([
                    'message' => 'Login required',
                    'error' => ($isQuiz ? 'Quiz' : 'Gaming').' exams require authentication. Please log in to continue.',
                    'code' => ($isQuiz ? 'QUIZ' : 'GAMING').'_REQUIRES_LOGIN',
                    'require_login' => true,
                ], 401);
            }
            $isPremium = $user->subscriptions()->where('status', 'active')->exists();
            if (! $isPremium) {
                return response()->json([
                    'message' => 'Premium required',
                    'error' => ($isQuiz ? 'Quiz' : 'Gaming').' exams require a premium subscription. Please upgrade to access.',
                    'code' => ($isQuiz ? 'QUIZ' : 'GAMING').'_REQUIRES_PREMIUM',
                    'require_premium' => true,
                ], 403);
            }
        }

        // Check daily attempt limit
        if ($this->hasExceededDailyLimit($user)) {
            $limit = $this->getExamAttemptLimit($user);

            return response()->json([
                'message' => 'Daily exam attempt limit exceeded',
                'limit' => $limit,
                'remaining_attempts' => 0,
            ], 403);
        }

        // Check password for protected exams
        if ($exam->password) {
            $providedPassword = $request->input('password');
            if (! $providedPassword || $providedPassword !== $exam->password) {
                return response()->json([
                    'message' => 'Password required',
                    'error' => 'This exam is password protected. Please enter the correct password to continue.',
                    'code' => 'PASSWORD_REQUIRED',
                    'require_password' => true,
                ], 403);
            }
        }

        $exam = Exam::findOrFail($id);

        // ── ACCESS: department + premium preview — the same decision the
        // question endpoints use (see ExamAccessService).
        $access = ExamAccessService::decideFor($user, $exam);

        if (! $access->allowed) {
            return response()->json($access->denialPayload(), 403);
        }

        $totalQuestions = $exam->questions->count();
        $accessQuestionIds = $user ? ExamAccessService::attemptQuestionIds($user, $exam) : null;

        // Determine how many questions to show
        $questionsToAttempt = $accessQuestionIds ? count($accessQuestionIds) : $totalQuestions;
        $questionLimit = $questionsToAttempt < $totalQuestions ? $questionsToAttempt : -1;

        // Create exam attempt
        // Determine mode - support both old and new values for backward compatibility
        $mode = $user === null ? 'study' : ($user->isPremium() ? 'gaming' : 'test');

        // Support backward compatibility for old client apps
        // Only allow mode override for guest users or valid mode values that user is entitled to
        $requestedMode = $request->input('mode');
        if ($requestedMode) {
            // For backward compatibility, map old client values
            $modeMap = [
                'guest' => 'study',
                'premium' => 'gaming',
                'standard' => 'test',
                'game' => 'gaming', // Alias for backward compatibility
            ];

            if (isset($modeMap[$requestedMode])) {
                $mappedMode = $modeMap[$requestedMode];
                // Only apply mapped mode if user is entitled to it
                if ($user === null) {
                    // Guest users can only get study mode
                    $mode = 'study';
                } elseif ($mappedMode === 'gaming') {
                    // Only premium users can get gaming mode
                    $mode = $user->isPremium() ? 'gaming' : 'test';
                } else {
                    $mode = $mappedMode;
                }
            } elseif (in_array($requestedMode, ['study', 'gaming', 'test'])) {
                // Direct mode values - validate user entitlement
                if ($user === null) {
                    $mode = 'study'; // Guests can only use study mode
                } elseif ($requestedMode === 'gaming' && ! $user->isPremium()) {
                    // Non-premium users cannot switch to gaming mode
                    $mode = 'test';
                } elseif ($requestedMode === 'gaming' && $user->isPremium()) {
                    $mode = 'gaming';
                } else {
                    $mode = $requestedMode;
                }
            }
        }

        $examMode = \App\Models\ExamMode::where('name', $mode)->first();
        if (!$examMode) {
            $examMode = \App\Models\ExamMode::first(); // Fallback to first available mode
        }
        $examModeId = $examMode ? $examMode->id : 1; // Default to 1 if table is empty

        $attemptData = [
            'exam_id' => $id,
            'start_time' => now(),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => $questionsToAttempt,
            'exam_mode_id' => $examModeId,
            'session_id' => $user === null ? $request->ip() : null,
            'user_id' => $user ? $user->id : null,
        ];

        $attempt = ExamAttempt::create($attemptData);

        return response()->json([
            'message' => 'Exam attempt started successfully',
            'attempt' => [
                'id' => $attempt->id,
                'exam_id' => $attempt->exam_id,
                'total_questions' => $attempt->total_questions,
                'status' => $attempt->status,
                'exam_mode_id' => $attempt->exam_mode_id,
                'mode' => $mode, // Keep for backward compatibility in response
                'start_time' => $attempt->start_time,
            ],
            'remaining_attempts' => $this->getRemainingAttempts($user) - 1,
            'access_info' => [
                'question_limit' => $questionLimit,
                'questions_accessible' => $questionsToAttempt,
                'total_questions' => $totalQuestions,
            ],
        ]);
    }

    /**
     * Submit exam attempt (public endpoint).
     * Uses server-side evaluation to prevent score manipulation.
     *
     * @param  int  $id
     */
    public function submitAttempt(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'answers' => 'nullable|array',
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

        // Get user if authenticated
        $user = $request->user();

        // Verify the attempt belongs to this user/guest session
        if ($user && $attempt->student_id != $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (! $user && $attempt->session_id != $request->ip()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Process submission server-side using ExamSubmissionService
        $submissionService = new ExamSubmissionService();
        $result = $submissionService->processSubmission($attempt, $request->answers ?? []);

        return response()->json([
            'message' => 'Exam submitted successfully',
            'result' => [
                'score' => $attempt->refresh()->score,
                'correct_answers' => $result['correct_answers'],
                'wrong_answers' => $result['wrong_answers'],
                'skipped_answers' => $result['skipped_answers'],
                'total_questions' => $result['total_questions'],
            ],
            'remaining_attempts' => $this->getRemainingAttempts($user),
        ]);
    }

    /**
     * Get exam categories (public endpoint).
     */
    public function getCategories(Request $request): \Illuminate\Http\JsonResponse
    {
        $perPage = $request->input('per_page', 10);
        if ($perPage === 'all' || $request->input('all') == 1) {
            $perPage = 1000; // Allow fetching all categories (up to 1000)
        } else {
            $perPage = is_numeric($perPage) ? (int)$perPage : 10;
        }

        $categories = \App\Models\ExamCategory::orderBy('name', 'asc')->paginate($perPage); // eager:ok

        return response()->json([
            'categories' => $categories->items(),
            'pagination' => [
                'current_page' => $categories->currentPage(),
                'last_page' => $categories->lastPage(),
                'per_page' => $categories->perPage(),
                'total' => $categories->total(),
            ],
        ]);
    }

    public function getByCategory(Request $request, $categoryId): \Illuminate\Http\JsonResponse
    {
        // Resolve category if slug is provided
        if (!is_numeric($categoryId)) {
            $category = ExamCategory::where('slug', $categoryId)->first();
            if (!$category) {
                return response()->json(['exams' => [], 'message' => 'Category not found'], 404);
            }
            $categoryId = $category->id;
        }

        $perPage = $request->input('per_page', $request->input('limit', 12));
        $perPage = is_numeric($perPage) ? (int)$perPage : 12;

        // Optimized query - only load necessary data
        $query = Exam::where('category_id', $categoryId)
            ->select(['id', 'exam_title', 'total_time', 'category_id', 'created_at'])
            ->with(['category' => function($query) {
                $query->select(['id', 'name', 'slug']);
            }])
            ->withCount(['questions as total_questions_count', 'questions as questions_count'])
            ->orderBy('created_at', 'desc');

        if ($request->has('query')) {
            $search = $request->query('query');
            $query->where('exam_title', 'like', "%{$search}%");
        }

        $exams = $query->paginate($perPage);

        return response()->json([
            'data' => collect($exams->items())->map(function ($exam) {
                return [
                    'id' => $exam->id,
                    'exam_title' => $exam->exam_title,
                    'total_time' => $exam->total_time,
                    'questions_count' => $exam->total_questions_count,
                    'created_at' => $exam->created_at,
                    'category' => $exam->category ? [
                        'id' => $exam->category->id,
                        'name' => $exam->category->name,
                        'slug' => $exam->category->slug,
                    ] : null,
                ];
            }),
            'exams' => $exams->items(), // Backward compatibility
            'questions_count' => $exams->sum('questions_count'),
            'pagination' => [
                'current_page' => $exams->currentPage(),
                'last_page' => $exams->lastPage(),
                'per_page' => $exams->perPage(),
                'total' => $exams->total(),
            ],
        ]);
    }
}
