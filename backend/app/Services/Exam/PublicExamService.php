<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\ExamSubmissionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PublicExamService
{
    /**
     * Determine the question limit based on user type and feature settings.
     */
    public function getQuestionLimit(?User $user): int
    {
        if ($user === null) {
            return SystemSetting::getGuestQuestionLimit();
        }
        if ($user->subscriptions()->where('status', 'active')->exists()) {
            return -1;
        }

        return SystemSetting::getNonPremiumQuestionLimit();
    }

    /**
     * Determine the exam attempt limit per day based on user type.
     */
    public function getExamAttemptLimit(?User $user): int
    {
        if ($user === null) {
            return SystemSetting::getGuestExamLimitPerDay();
        }
        if ($user->subscriptions()->where('status', 'active')->exists()) {
            return -1;
        }

        return SystemSetting::getNonPremiumExamLimitPerDay();
    }

    /**
     * Check if user has exceeded their daily exam attempt limit.
     */
    public function hasExceededDailyLimit(?User $user): bool
    {
        $limit = $this->getExamAttemptLimit($user);

        if ($limit === -1) {
            return false;
        }

        $todayAttempts = ExamAttempt::whereDate('start_time', today());

        if ($user !== null) {
            $todayAttempts->where('user_id', $user->id);
        } else {
            $sessionId = session()->getId() ?? Str::random(40);
            $todayAttempts->where('session_id', $sessionId);
        }

        return $todayAttempts->count() >= $limit;
    }

    /**
     * Get remaining exam attempts for today.
     */
    public function getRemainingAttempts(?User $user): int
    {
        $limit = $this->getExamAttemptLimit($user);

        if ($limit === -1) {
            return -1;
        }

        $todayAttempts = ExamAttempt::whereDate('start_time', today());

        if ($user !== null) {
            $todayAttempts->where('user_id', $user->id);
        } else {
            $sessionId = session()->getId() ?? Str::random(40);
            $todayAttempts->where('session_id', $sessionId);
        }

        return max(0, $limit - $todayAttempts->count());
    }

    /**
     * Get paginated public exams.
     */
    public function getPublicExams(?User $user = null, ?string $categorySlug = null, ?string $search = null, int $perPage = 12): array
    {
        $isPremium = $user && $user->subscriptions()->where('status', 'active')->exists();

        $query = Exam::with(['category', 'createdBy'])
            ->withCount(['questions as total_questions_count', 'questions as questions_count'])
            ->orderBy('created_at', 'desc');

        if ($search) {
            $query->where('exam_title', 'like', "%{$search}%");
        }

        if ($categorySlug) {
            $query->whereHas('category', function ($q) use ($categorySlug) {
                $q->where('slug', $categorySlug);
            });
        }

        if (!$isPremium) {
            $query->whereHas('category', function ($q) {
                $q->whereNotIn('slug', ['quiz', 'daily-quiz']);
            });
        }

        $exams = $query->paginate($perPage);

        return [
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
            'exams' => $exams->items(),
            'pagination' => [
                'current_page' => $exams->currentPage(),
                'last_page' => $exams->lastPage(),
                'per_page' => $exams->perPage(),
                'total' => $exams->total(),
            ],
        ];
    }

    /**
     * Get a single public exam.
     */
    public function getPublicExam(int $id): array
    {
        $exam = Exam::with(['category', 'createdBy'])
            ->withCount(['questions as total_questions_count', 'questions as questions_count'])
            ->findOrFail($id);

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
    }

    /**
     * Get exam questions with limit enforcement.
     */
    public function getQuestions(?User $user, int $id, ?string $mode = null): array
    {
        $exam = Exam::with('category')->find($id);

        if (!$exam) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Exam not found');
        }

        $isQuiz = $exam->category && in_array($exam->category->slug, ['quiz', 'daily-quiz']);

        if ($exam->isGaming() || $isQuiz) {
            if (!$user) {
                throw new \App\Exceptions\AuthenticationRequiredException(
                    ($isQuiz ? 'Quiz' : 'Gaming') . ' exams require authentication. Please log in to continue.',
                    ($isQuiz ? 'QUIZ' : 'GAMING') . '_REQUIRES_LOGIN'
                );
            }
            $isPremium = $user->subscriptions()->where('status', 'active')->exists();
            if (!$isPremium) {
                throw new \App\Exceptions\PremiumRequiredException(
                    ($isQuiz ? 'Quiz' : 'Gaming') . ' exams require a premium subscription. Please upgrade to access.',
                    ($isQuiz ? 'QUIZ' : 'GAMING') . '_REQUIRES_PREMIUM'
                );
            }
        }

        if ($this->hasExceededDailyLimit($user)) {
            throw new \App\Exceptions\DailyLimitExceededException(
                'Daily exam attempt limit exceeded',
                $this->getExamAttemptLimit($user)
            );
        }

        $questionLimit = $this->getQuestionLimit($user);

        $pivotCount = DB::table('exam_questions')->where('exam_id', $id)->count();
        $totalQuestions = $pivotCount;

        $query = \App\Models\Question::with(['options', 'topic', 'passage']);

        if ($pivotCount > 0) {
            $query->join('exam_questions', 'questions.id', '=', 'exam_questions.question_id')
                ->where('exam_questions.exam_id', $id)
                ->select('questions.*', 'exam_questions.order_number', 'exam_questions.points')
                ->orderBy('exam_questions.order_number', 'asc');
        } else {
            $query->select('questions.*')
                ->addSelect(DB::raw('ROW_NUMBER() OVER(ORDER BY id ASC) as order_number'))
                ->addSelect(DB::raw('1 as points'));
        }

        $showCorrectAnswers = $mode === 'study';
        $isLimited = $questionLimit > 0 && $totalQuestions > $questionLimit;

        if ($isLimited) {
            $limitedQuestions = $query->limit($questionLimit)->get();

            return [
                'exam' => [
                    'id' => $exam->id,
                    'exam_title' => $exam->exam_title,
                    'total_time' => $exam->total_time,
                ],
                'questions' => $limitedQuestions->map(function ($question) use ($showCorrectAnswers) {
                    return [
                        'id' => $question->id,
                        'order_number' => $question->order_number,
                        'points' => $question->points,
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
                            'options' => $question->options->map(function ($option) use ($showCorrectAnswers) {
                                $data = [
                                    'id' => $option->id,
                                    'option_text' => $option->option_text,
                                ];
                                if ($showCorrectAnswers) {
                                    $data['is_correct'] = (bool) $option->is_correct;
                                }
                                return $data;
                            }),
                        ],
                    ];
                }),
                'limit_info' => [
                    'question_limit' => $questionLimit,
                    'total_questions' => $totalQuestions,
                    'showing_questions' => $questionLimit,
                    'has_limit' => true,
                    'message' => "Showing {$questionLimit} of {$totalQuestions} questions. " .
                        ($user === null ? 'Register' : 'Upgrade to premium') . ' to access all questions.',
                ],
                'remaining_attempts' => $this->getRemainingAttempts($user),
            ];
        }

        $allQuestions = $query->get();

        return [
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'total_time' => $exam->total_time,
            ],
            'questions' => $allQuestions->map(function ($question) use ($showCorrectAnswers) {
                return [
                    'id' => $question->id,
                    'order_number' => $question->order_number,
                    'points' => $question->points,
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
                        'options' => $question->options->map(function ($option) use ($showCorrectAnswers) {
                            $data = [
                                'id' => $option->id,
                                'option_text' => $option->option_text,
                            ];
                            if ($showCorrectAnswers) {
                                $data['is_correct'] = (bool) $option->is_correct;
                            }
                            return $data;
                        }),
                    ],
                ];
            }),
            'limit_info' => [
                'question_limit' => $questionLimit,
                'total_questions' => $totalQuestions,
                'showing_questions' => $totalQuestions,
                'has_limit' => false,
                'message' => 'You have full access to all questions.',
            ],
            'remaining_attempts' => $this->getRemainingAttempts($user),
        ];
    }

    /**
     * Start a guest exam attempt.
     */
    public function startAttempt(?User $user, int $id, ?string $requestedMode = null, ?string $password = null): array
    {
        $exam = Exam::with('category')->findOrFail($id);

        $isQuiz = $exam->category && in_array($exam->category->slug, ['quiz', 'daily-quiz']);

        if ($exam->isGaming() || $isQuiz) {
            if (!$user) {
                throw new \App\Exceptions\AuthenticationRequiredException(
                    ($isQuiz ? 'Quiz' : 'Gaming') . ' exams require authentication.',
                    ($isQuiz ? 'QUIZ' : 'GAMING') . '_REQUIRES_LOGIN'
                );
            }
            $isPremium = $user->subscriptions()->where('status', 'active')->exists();
            if (!$isPremium) {
                throw new \App\Exceptions\PremiumRequiredException(
                    ($isQuiz ? 'Quiz' : 'Gaming') . ' exams require a premium subscription.',
                    ($isQuiz ? 'QUIZ' : 'GAMING') . '_REQUIRES_PREMIUM'
                );
            }
        }

        if ($this->hasExceededDailyLimit($user)) {
            throw new \App\Exceptions\DailyLimitExceededException(
                'Daily exam attempt limit exceeded',
                $this->getExamAttemptLimit($user)
            );
        }

        if ($exam->password) {
            if (!$password || $password !== $exam->password) {
                throw new \App\Exceptions\PasswordRequiredException('This exam is password protected.');
            }
        }

        $questionLimit = $this->getQuestionLimit($user);
        $totalQuestions = $exam->questions->count();
        $questionsToAttempt = $questionLimit > 0 ? min($questionLimit, $totalQuestions) : $totalQuestions;

        $mode = $user === null ? 'study' : ($user->isPremium() ? 'gaming' : 'test');

        if ($requestedMode) {
            $modeMap = [
                'guest' => 'study',
                'premium' => 'gaming',
                'standard' => 'test',
                'game' => 'gaming',
            ];

            if (isset($modeMap[$requestedMode])) {
                $mappedMode = $modeMap[$requestedMode];
                if ($user === null) {
                    $mode = 'study';
                } elseif ($mappedMode === 'gaming') {
                    $mode = $user->isPremium() ? 'gaming' : 'test';
                } else {
                    $mode = $mappedMode;
                }
            } elseif (in_array($requestedMode, ['study', 'gaming', 'test'])) {
                if ($user === null) {
                    $mode = 'study';
                } elseif ($requestedMode === 'gaming' && !$user->isPremium()) {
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
            $examMode = \App\Models\ExamMode::first();
        }
        $examModeId = $examMode ? $examMode->id : 1;

        $attempt = ExamAttempt::create([
            'exam_id' => $id,
            'start_time' => now(),
            'status' => 'started',
            'attempt_status' => 'active',
            'total_questions' => $questionsToAttempt,
            'exam_mode_id' => $examModeId,
            'session_id' => $user === null ? request()->ip() : null,
            'user_id' => $user ? $user->id : null,
        ]);

        return [
            'attempt' => [
                'id' => $attempt->id,
                'exam_id' => $attempt->exam_id,
                'total_questions' => $attempt->total_questions,
                'status' => $attempt->status,
                'exam_mode_id' => $attempt->exam_mode_id,
                'mode' => $mode,
                'start_time' => $attempt->start_time,
            ],
            'remaining_attempts' => $this->getRemainingAttempts($user) - 1,
            'access_info' => [
                'question_limit' => $questionLimit,
                'questions_accessible' => $questionsToAttempt,
                'total_questions' => $totalQuestions,
            ],
        ];
    }

    /**
     * Submit exam attempt.
     */
    public function submitAttempt(?User $user, int $id, ?array $answers = null): array
    {
        $attempt = ExamAttempt::findOrFail($id);

        if ($attempt->status === 'completed') {
            throw new \InvalidArgumentException('This exam attempt is already completed');
        }

        if ($user && $attempt->student_id != $user->id) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Unauthorized');
        }

        if (!$user && $attempt->session_id != request()->ip()) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Unauthorized');
        }

        $submissionService = new ExamSubmissionService();
        $result = $submissionService->processSubmission($attempt, $answers ?? []);

        return [
            'score' => $attempt->refresh()->score,
            'correct_answers' => $result['correct_answers'],
            'wrong_answers' => $result['wrong_answers'],
            'skipped_answers' => $result['skipped_answers'],
            'total_questions' => $result['total_questions'],
        ];
    }

    /**
     * Get exam categories.
     */
    public function getCategories(int $perPage = 10): array
    {
        if ($perPage === 1000) {
            $perPage = 1000;
        }

        $categories = \App\Models\ExamCategory::orderBy('name', 'asc')->paginate($perPage);

        return [
            'categories' => $categories->items(),
            'pagination' => [
                'current_page' => $categories->currentPage(),
                'last_page' => $categories->lastPage(),
                'per_page' => $categories->perPage(),
                'total' => $categories->total(),
            ],
        ];
    }

    /**
     * Get exams by category.
     */
    public function getByCategory(string $categoryId, ?string $search = null, int $perPage = 12): array
    {
        if (!is_numeric($categoryId)) {
            $category = ExamCategory::where('slug', $categoryId)->first();
            if (!$category) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Category not found');
            }
            $categoryId = $category->id;
        }

        $query = Exam::where('category_id', $categoryId)
            ->select(['id', 'exam_title', 'total_time', 'category_id', 'created_at'])
            ->with(['category' => function ($query) {
                $query->select(['id', 'name', 'slug']);
            }])
            ->withCount(['questions as total_questions_count', 'questions as questions_count'])
            ->orderBy('created_at', 'desc');

        if ($search) {
            $query->where('exam_title', 'like', "%{$search}%");
        }

        $exams = $query->paginate($perPage);

        return [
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
            'exams' => $exams->items(),
            'questions_count' => $exams->sum('questions_count'),
            'pagination' => [
                'current_page' => $exams->currentPage(),
                'last_page' => $exams->lastPage(),
                'per_page' => $exams->perPage(),
                'total' => $exams->total(),
            ],
        ];
    }
}
