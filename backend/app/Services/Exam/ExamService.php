<?php

namespace App\Services\Exam;

use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\Milestone;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ExamService
{
    protected TelegramService $telegramService;

    public function __construct(TelegramService $telegramService)
    {
        $this->telegramService = $telegramService;
    }

    /**
     * Get paginated exams with relations.
     */
    public function getPaginated(array $filters = [], ?User $user = null): LengthAwarePaginator
    {
        $perPage = $filters['per_page'] ?? 10;
        $relations = ['category', 'creator', 'department.college'];

        $query = Exam::with($relations);

        $isAdmin = $user && in_array($user->role, ['admin', 'encoder', 'teacher']);
        if (!$isAdmin && empty($filters['include_inactive'])) {
            $query->active();
        }

        return $query->orderBy('created_at', 'desc')->paginate($perPage);
    }

    /**
     * Get a single exam with relations.
     */
    public function findById(int $id, array $include = []): Exam
    {
        $relations = ['category', 'creator'];
        if (in_array('questions', $include)) {
            $relations[] = 'questions';
        }

        return Exam::with($relations)->findOrFail($id);
    }

    /**
     * Get exam with full details including questions, options, topics, images, passages.
     */
    public function getWithQuestions(int $id): Exam
    {
        $exam = Exam::with([
            'category',
            'creator',
            'questions.options',
            'questions.topic',
            'questions.images',
            'questions.passage',
        ])->find($id);

        if (!$exam) {
            throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Exam not found');
        }

        return $exam;
    }

    /**
     * Create a new exam.
     */
    public function create(array $data): Exam
    {
        $category = ExamCategory::findOrFail($data['category_id']);
        if ($category->is_real_exam && empty($data['password'])) {
            throw new \InvalidArgumentException('Real exam categories require a password.');
        }

        if (empty($data['created_by']) && auth()->check()) {
            $data['created_by'] = auth()->id();
        }

        if (!isset($data['is_active'])) {
            $data['is_active'] = true;
        }

        $exam = Exam::create($data);

        if ($exam->created_by) {
            Milestone::where('encoder_id', $exam->created_by)
                ->where('target_type', 'exams')
                ->where('status', 'active')
                ->whereDate('period_start', '<=', now())
                ->whereDate('period_end', '>=', now())
                ->increment('current_count');
        }

        return $exam->load(['category', 'creator']);
    }

    /**
     * Create exam from topic questions.
     */
    public function createFromTopic(array $data): Exam
    {
        $topic = Topic::findOrFail($data['topic_id']);
        $category = ExamCategory::findOrFail($data['category_id']);

        $questions = Question::where('topic_id', $topic->id)
            ->where('approved', true)
            ->get();

        if ($questions->isEmpty()) {
            throw new \InvalidArgumentException('No approved questions found for this topic');
        }

        if (!empty($data['shuffle'])) {
            $questions = $questions->shuffle();
        }

        $limit = $data['limit'] ?? null;
        if ($limit && $limit < $questions->count()) {
            $questions = $questions->take($limit);
        }

        if ($category->is_real_exam && empty($data['password'])) {
            throw new \InvalidArgumentException('Real exam categories require a password.');
        }

        $exam = Exam::create([
            'exam_title' => $topic->topic_name,
            'category_id' => $data['category_id'],
            'department_id' => $data['department_id'] ?? null,
            'password' => $data['password'] ?? null,
            'total_time' => 60,
            'is_active' => true,
            'created_by' => auth()->id() ?? 1,
        ]);

        foreach ($questions as $index => $question) {
            $question->update([
                'exam_id' => $exam->id,
                'order_number' => $index + 1,
            ]);
        }

        return $exam->load('category');
    }

    /**
     * Create exam from selected questions.
     */
    public function createFromQuestions(array $data): Exam
    {
        $questionIds = $data['question_ids'];
        $categoryId = $data['category_id'];

        $firstQuestion = Question::with('topic')->find($questionIds[0]);
        $category = ExamCategory::findOrFail($categoryId);

        if ($category->is_real_exam && empty($data['password'])) {
            throw new \InvalidArgumentException('Real exam categories require a password.');
        }

        $topicName = $firstQuestion && $firstQuestion->topic
            ? $firstQuestion->topic->topic_name
            : 'General';

        $examTitle = $data['exam_title'] ?? $topicName;

        $exam = Exam::create([
            'exam_title' => $examTitle,
            'password' => $data['password'] ?? null,
            'total_time' => $data['total_time'] ?? 30,
            'category_id' => $categoryId,
            'department_id' => $data['department_id'] ?? null,
            'created_by' => auth()->check() ? auth()->id() : null,
            'is_active' => $data['is_active'] ?? true,
        ]);

        $orderNumber = 1;
        foreach ($questionIds as $questionId) {
            $question = Question::findOrFail($questionId);
            $question->update([
                'exam_id' => $exam->id,
                'order_number' => $orderNumber++,
            ]);
        }

        if ($exam->created_by) {
            Milestone::where('encoder_id', $exam->created_by)
                ->where('target_type', 'exams')
                ->where('status', 'active')
                ->whereDate('period_start', '<=', now())
                ->whereDate('period_end', '>=', now())
                ->increment('current_count');
        }

        return $exam->load(['category', 'creator']);
    }

    /**
     * Update an exam.
     */
    public function update(int $id, array $data): Exam
    {
        $exam = Exam::findOrFail($id);
        $exam->update($data);

        return $exam;
    }

    /**
     * Update exam settings.
     */
    public function updateSettings(int $id, array $data, ?User $user = null): Exam
    {
        $exam = Exam::findOrFail($id);

        if ($user && !in_array($user->role, ['admin', 'encoder']) && $exam->created_by !== $user->id) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Unauthorized');
        }

        $exam->update($data);

        return $exam;
    }

    /**
     * Delete an exam.
     */
    public function delete(int $id): bool
    {
        $exam = Exam::findOrFail($id);

        return $exam->delete();
    }

    /**
     * Get exams by category.
     */
    public function getByCategory(string $categoryId, array $include = []): LengthAwarePaginator
    {
        if (!is_numeric($categoryId)) {
            $category = ExamCategory::where('slug', $categoryId)->first();
            if (!$category) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Category not found');
            }
            $categoryId = $category->id;
        }

        $relations = ['category', 'creator'];
        if (in_array('questions', $include)) {
            $relations[] = 'questions';
        }

        return Exam::where('category_id', $categoryId)
            ->with($relations)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    /**
     * Get exams by type (slug).
     */
    public function getByType(string $type, array $include = []): LengthAwarePaginator
    {
        $relations = ['category', 'creator'];
        if (in_array('questions', $include)) {
            $relations[] = 'questions';
        }

        return Exam::whereHas('category', function ($q) use ($type) {
            $q->where('slug', $type);
        })
            ->with($relations)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    /**
     * Get exams with statistics.
     */
    public function getWithStatistics(int $perPage = 10): LengthAwarePaginator
    {
        return Exam::withCount(['questions', 'examAttempts'])
            ->with(['category', 'creator'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Search exams by title.
     */
    public function search(string $query, array $include = []): LengthAwarePaginator
    {
        $relations = ['category', 'creator'];
        if (in_array('questions', $include)) {
            $relations[] = 'questions';
        }

        return Exam::where('exam_title', 'like', '%' . $query . '%')
            ->with($relations)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    /**
     * Get available exams for students (with caching).
     */
    public function getAvailableExams(int $page = 1, array $include = []): LengthAwarePaginator
    {
        $cacheKey = 'public_exams_page_' . $page;

        return Cache::remember($cacheKey, 300, function () use ($include) {
            $relations = ['category', 'creator'];
            if (in_array('examQuestions', $include)) {
                $relations[] = 'questions';
            }

            return Exam::active()
                ->with($relations)
                ->withCount(['questions'])
                ->orderBy('created_at', 'desc')
                ->paginate(10);
        });
    }

    /**
     * Get exam dashboard overview.
     */
    public function getDashboardOverview(): array
    {
        $totalExams = Exam::count();
        $examsByType = Exam::join('exam_categories', 'exams.category_id', '=', 'exam_categories.id')
            ->select('exam_categories.slug as type', 'exam_categories.name')
            ->selectRaw('COUNT(exams.id) as count')
            ->groupBy('exam_categories.slug', 'exam_categories.name')
            ->get();

        $examsByCategory = Exam::select('category_id')
            ->selectRaw('COUNT(*) as count')
            ->with(['category:id,name'])
            ->groupBy('category_id')
            ->get();

        $recentExams = Exam::with(['category', 'creator'])
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        $popularExams = Exam::withCount(['examAttempts'])
            ->with(['category', 'creator'])
            ->orderBy('exam_attempts_count', 'desc')
            ->limit(5)
            ->get();

        return [
            'total_exams' => $totalExams,
            'exams_by_category' => $examsByCategory,
            'exams_by_type' => $examsByType,
            'recent_exams' => $recentExams,
            'popular_exams' => $popularExams,
        ];
    }

    /**
     * Get exam performance statistics.
     */
    public function getPerformanceStatistics(int $id): array
    {
        $exam = Exam::findOrFail($id);

        $totalAttempts = ExamAttempt::where('exam_id', $id)->count();
        $completedAttempts = ExamAttempt::where('exam_id', $id)->where('status', 'completed')->count();
        $averageScore = ExamAttempt::where('exam_id', $id)->where('status', 'completed')->avg('score');
        $averageTime = ExamAttempt::where('exam_id', $id)->where('status', 'completed')->avg('time_taken');

        return [
            'exam' => $exam,
            'total_attempts' => $totalAttempts,
            'completed_attempts' => $completedAttempts,
            'average_score' => round($averageScore ?? 0, 2),
            'average_time' => round($averageTime ?? 0, 2),
        ];
    }

    /**
     * Get exam results (attempts) for the creator.
     */
    public function getResults(int $id, ?User $user = null, int $perPage = 10): array
    {
        $exam = Exam::findOrFail($id);

        if ($user && $user->role !== 'admin' && $exam->created_by !== $user->id) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Unauthorized access');
        }

        $attempts = ExamAttempt::where('exam_id', $id)
            ->with(['student:id,name,email'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return [
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'total_questions' => $exam->questions()->count(),
            ],
            'results' => $attempts->getCollection()->map(function ($attempt) {
                return [
                    'id' => $attempt->id,
                    'student_name' => $attempt->student ? $attempt->student->name : 'Guest',
                    'student_email' => $attempt->student ? $attempt->student->email : null,
                    'score' => $attempt->score,
                    'correct_answers' => $attempt->correct_answers,
                    'wrong_answers' => $attempt->wrong_answers,
                    'skipped_answers' => $attempt->skipped_answers,
                    'total_questions' => $attempt->total_questions,
                    'time_taken' => $attempt->time_taken,
                    'status' => $attempt->status,
                    'submitted_at' => $attempt->end_time,
                ];
            }),
            'pagination' => [
                'current_page' => $attempts->currentPage(),
                'last_page' => $attempts->lastPage(),
                'per_page' => $attempts->perPage(),
                'total' => $attempts->total(),
            ],
        ];
    }

    /**
     * Get exams created by a specific user.
     */
    public function getByCreator(int $userId, array $include = []): LengthAwarePaginator
    {
        $relations = ['category', 'creator'];
        if (in_array('questions', $include)) {
            $relations[] = 'questions';
        }

        return Exam::where('created_by', $userId)
            ->with($relations)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    /**
     * Get daily quiz exams.
     */
    public function getDailyQuizzes(array $include = []): LengthAwarePaginator
    {
        $relations = ['category', 'creator'];
        if (in_array('questions', $include)) {
            $relations[] = 'questions';
        }

        return Exam::dailyQuiz()
            ->with($relations)
            ->orderBy('created_at', 'desc')
            ->paginate(10);
    }

    /**
     * Get exams with question count filtering.
     */
    public function getByQuestionCount(?int $minQuestions = null, ?int $maxQuestions = null, array $include = []): LengthAwarePaginator
    {
        $relations = ['category', 'creator'];
        if (in_array('questions', $include)) {
            $relations[] = 'questions';
        }

        $query = Exam::with($relations)->withCount('questions');

        if ($minQuestions !== null) {
            $query->having('questions_count', '>=', $minQuestions);
        }

        if ($maxQuestions !== null) {
            $query->having('questions_count', '<=', $maxQuestions);
        }

        return $query->orderBy('questions_count', 'desc')->paginate(10);
    }

    /**
     * Get questions with similar topic across exams in the same category.
     */
    public function getQuestionsByTopicAndCategory(int $topicId, int $categoryId): array
    {
        $topic = Topic::findOrFail($topicId);

        $exams = Exam::where('category_id', $categoryId)
            ->with(['questions.topic'])
            ->get();

        $questions = [];
        $examTitles = [];

        foreach ($exams as $exam) {
            $examTitles[] = $exam->exam_title;
            foreach ($exam->questions as $question) {
                if ($question->topic_id == $topicId) {
                    $questions[] = [
                        'question_id' => $question->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'difficulty_level' => $question->difficulty_level,
                        'exam_title' => $exam->exam_title,
                        'exam_id' => $exam->id,
                        'points' => $question->points ?? 1,
                    ];
                }
            }
        }

        return [
            'topic' => [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
            ],
            'category_id' => $categoryId,
            'exam_titles' => array_unique($examTitles),
            'total_questions' => count($questions),
            'questions' => $questions,
        ];
    }

    /**
     * Get all questions from a specific exam title search.
     */
    public function getQuestionsByExamTitle(string $title): array
    {
        $exams = Exam::where('exam_title', 'like', '%' . $title . '%')
            ->with(['questions.topic', 'category'])
            ->get();

        $allQuestions = [];

        foreach ($exams as $exam) {
            foreach ($exam->questions as $question) {
                $allQuestions[] = [
                    'question_id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'difficulty_level' => $question->difficulty_level,
                    'topic' => $question->topic ? [
                        'id' => $question->topic->id,
                        'topic_name' => $question->topic->topic_name,
                    ] : null,
                    'exam_id' => $exam->id,
                    'exam_title' => $exam->exam_title,
                    'category' => $exam->category ? $exam->category->name : null,
                    'points' => $question->points ?? 1,
                ];
            }
        }

        return [
            'search_title' => $title,
            'matching_exams' => $exams->count(),
            'total_questions' => count($allQuestions),
            'questions' => $allQuestions,
        ];
    }

    /**
     * Get total questions count grouped by topic for a specific exam.
     */
    public function getQuestionsByTopicForExam(int $examId): array
    {
        $exam = Exam::with(['category'])->findOrFail($examId);

        $topicStats = DB::table('exam_questions')
            ->join('questions', 'exam_questions.question_id', '=', 'questions.id')
            ->join('topics', 'questions.topic_id', '=', 'topics.id')
            ->where('exam_questions.exam_id', $examId)
            ->select('topics.id as topic_id', 'topics.topic_name')
            ->selectRaw('COUNT(questions.id) as question_count')
            ->groupBy('topics.id', 'topics.topic_name')
            ->orderBy('question_count', 'desc')
            ->get();

        $totalQuestions = $topicStats->sum('question_count');

        return [
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'category' => $exam->category ? $exam->category->name : null,
            ],
            'total_questions' => $totalQuestions,
            'topics' => $topicStats,
        ];
    }

    /**
     * Get questions with same topic across all exams with count.
     */
    public function getQuestionsWithSameTopicAcrossExams(?int $topicId = null, ?int $categoryId = null): array
    {
        $query = Exam::with(['category', 'questions.topic', 'questions.options']);

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        $exams = $query->get();

        $topicQuestions = [];

        foreach ($exams as $exam) {
            foreach ($exam->questions as $question) {
                if (!$question || !$question->topic) {
                    continue;
                }

                if ($topicId && $question->topic_id != $topicId) {
                    continue;
                }

                $tId = $question->topic->id;
                $topicName = $question->topic->topic_name;

                if (!isset($topicQuestions[$tId])) {
                    $topicQuestions[$tId] = [
                        'topic_id' => $tId,
                        'topic_name' => $topicName,
                        'exams' => [],
                    ];
                }

                $examKey = $exam->id;
                if (!isset($topicQuestions[$tId]['exams'][$examKey])) {
                    $topicQuestions[$tId]['exams'][$examKey] = [
                        'exam_id' => $exam->id,
                        'exam_title' => $exam->exam_title,
                        'question_count' => 0,
                        'questions' => [],
                    ];
                }

                $topicQuestions[$tId]['exams'][$examKey]['question_count']++;
                $topicQuestions[$tId]['exams'][$examKey]['questions'][] = [
                    'question_id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'difficulty_level' => $question->difficulty_level,
                    'points' => $question->points ?? 1,
                    'order_number' => $question->order_number,
                ];
            }
        }

        foreach ($topicQuestions as &$topic) {
            $topic['exams'] = array_values($topic['exams']);
        }

        return [
            'topics' => array_values($topicQuestions),
            'total_topics' => count($topicQuestions),
        ];
    }

    /**
     * Get all unique topics with their question counts across all exams.
     */
    public function getTopicsWithExamCounts(?int $categoryId = null): array
    {
        $query = Question::join('exam_questions', 'questions.id', '=', 'exam_questions.question_id')
            ->join('exams', 'exam_questions.exam_id', '=', 'exams.id')
            ->join('topics', 'questions.topic_id', '=', 'topics.id');

        if ($categoryId) {
            $query->where('exams.category_id', $categoryId);
        }

        $topicStats = $query
            ->select(
                'topics.id as topic_id',
                'topics.topic_name',
                'exams.id as exam_id',
                'exams.exam_title'
            )
            ->selectRaw('COUNT(questions.id) as question_count')
            ->groupBy('topics.id', 'topics.topic_name', 'exams.id', 'exams.exam_title')
            ->orderBy('topics.topic_name')
            ->orderBy('question_count', 'desc')
            ->get();

        $groupedTopics = [];
        foreach ($topicStats as $stat) {
            $tId = $stat->topic_id;
            if (!isset($groupedTopics[$tId])) {
                $groupedTopics[$tId] = [
                    'topic_id' => $tId,
                    'topic_name' => $stat->topic_name,
                    'exams' => [],
                ];
            }
            $groupedTopics[$tId]['exams'][] = [
                'exam_id' => $stat->exam_id,
                'exam_title' => $stat->exam_title,
                'question_count' => (int) $stat->question_count,
            ];
        }

        return [
            'topics' => array_values($groupedTopics),
            'total_topics' => count($groupedTopics),
        ];
    }

    /**
     * Get top topics for each exam in a category.
     */
    public function getTopTopicsByCategory(int $categoryId): array
    {
        ExamCategory::findOrFail($categoryId);

        $exams = Exam::where('category_id', $categoryId)
            ->with(['category'])
            ->get();

        $result = [];

        foreach ($exams as $exam) {
            $topicStats = DB::table('exam_questions')
                ->join('questions', 'exam_questions.question_id', '=', 'questions.id')
                ->join('topics', 'questions.topic_id', '=', 'topics.id')
                ->where('exam_questions.exam_id', $exam->id)
                ->select('topics.id as topic_id', 'topics.topic_name')
                ->selectRaw('COUNT(questions.id) as question_count')
                ->groupBy('topics.id', 'topics.topic_name')
                ->orderBy('question_count', 'desc')
                ->limit(5)
                ->get();

            $result[] = [
                'exam_id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'total_questions' => $topicStats->sum('question_count'),
                'top_topics' => $topicStats,
            ];
        }

        usort($result, function ($a, $b) {
            return $b['total_questions'] - $a['total_questions'];
        });

        return [
            'category_id' => $categoryId,
            'exams' => $result,
        ];
    }

    /**
     * Activate an exam.
     */
    public function activate(int $id): Exam
    {
        $exam = Exam::findOrFail($id);
        $exam->update(['is_active' => true]);

        return $exam;
    }

    /**
     * Deactivate an exam.
     */
    public function deactivate(int $id): Exam
    {
        $exam = Exam::findOrFail($id);
        $exam->update(['is_active' => false]);

        return $exam;
    }

    /**
     * Toggle exam active status.
     */
    public function toggleStatus(int $id): Exam
    {
        $exam = Exam::findOrFail($id);
        $exam->update(['is_active' => !$exam->is_active]);

        return $exam;
    }

    /**
     * Get student's exam attempt progress with question details.
     */
    public function getStudentExamAttemptDetails(int $examId, int $userId): array
    {
        $exam = Exam::with('questions')->findOrFail($examId);

        $attempt = ExamAttempt::with('studentAnswers.question')
            ->where('exam_id', $examId)
            ->where('user_id', $userId)
            ->latest('start_time')
            ->first();

        if (!$attempt) {
            return [
                'exam' => [
                    'id' => $exam->id,
                    'exam_title' => $exam->exam_title,
                    'total_questions' => $exam->questions->count(),
                ],
                'attempt' => null,
                'questions_attempted' => 0,
                'questions_total' => $exam->questions->count(),
                'completion_percentage' => 0,
            ];
        }

        $examQuestions = $exam->questions;
        $totalQuestions = $examQuestions->count();
        $answeredQuestionIds = $attempt->studentAnswers->pluck('question_id')->toArray();
        $questionsAttempted = count($answeredQuestionIds);
        $completionPercentage = $totalQuestions > 0
            ? round(($questionsAttempted / $totalQuestions) * 100, 2)
            : 0;

        $questionDetails = $examQuestions->map(function ($question) use ($answeredQuestionIds, $attempt) {
            $studentAnswer = $attempt->studentAnswers->firstWhere('question_id', $question->id);

            return [
                'question_id' => $question->id,
                'question_text' => $question->question_text,
                'question_type' => $question->question_type,
                'points' => $question->points,
                'order_number' => $question->order_number,
                'attempted' => in_array($question->id, $answeredQuestionIds),
                'is_correct' => $studentAnswer ? $studentAnswer->is_correct : null,
                'selected_option' => $studentAnswer ? $studentAnswer->selected_option : null,
                'answer_text' => $studentAnswer ? $studentAnswer->answer_text : null,
                'points_earned' => $studentAnswer ? $studentAnswer->points : null,
                'answered_at' => $studentAnswer ? $studentAnswer->answered_at : null,
            ];
        });

        $correctAnswers = $attempt->studentAnswers->where('is_correct', true)->count();
        $wrongAnswers = $attempt->studentAnswers->where('is_correct', false)->count();
        $totalPoints = $attempt->studentAnswers->sum('points');

        return [
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'category_id' => $exam->category_id,
                'total_time' => $exam->total_time,
                'total_questions' => $totalQuestions,
            ],
            'attempt' => [
                'id' => $attempt->id,
                'start_time' => $attempt->start_time,
                'end_time' => $attempt->end_time,
                'status' => $attempt->status,
                'score' => $attempt->score,
                'time_taken' => $attempt->time_taken,
                'correct_answers' => $correctAnswers,
                'wrong_answers' => $wrongAnswers,
                'total_points' => $totalPoints,
            ],
            'progress' => [
                'questions_attempted' => $questionsAttempted,
                'questions_total' => $totalQuestions,
                'questions_remaining' => $totalQuestions - $questionsAttempted,
                'completion_percentage' => $completionPercentage,
            ],
            'question_details' => $questionDetails,
        ];
    }

    /**
     * Get all student attempts for an exam (admin view).
     */
    public function getExamStudentAttempts(int $examId): array
    {
        $exam = Exam::with('questions')->findOrFail($examId);

        $attempts = ExamAttempt::with(['user', 'studentAnswers'])
            ->where('exam_id', $examId)
            ->orderBy('start_time', 'desc')
            ->get();

        $totalQuestions = $exam->questions->count();

        $formattedAttempts = $attempts->map(function ($attempt) use ($totalQuestions) {
            $questionsAttempted = $attempt->studentAnswers->count();
            $completionPercentage = $totalQuestions > 0
                ? round(($questionsAttempted / $totalQuestions) * 100, 2)
                : 0;

            return [
                'attempt_id' => $attempt->id,
                'student' => [
                    'id' => $attempt->user?->id,
                    'name' => $attempt->user?->name,
                    'email' => $attempt->user?->email,
                ],
                'start_time' => $attempt->start_time,
                'end_time' => $attempt->end_time,
                'status' => $attempt->status,
                'score' => $attempt->score,
                'time_taken' => $attempt->time_taken,
                'questions_attempted' => $questionsAttempted,
                'questions_total' => $totalQuestions,
                'completion_percentage' => $completionPercentage,
                'correct_answers' => $attempt->studentAnswers->where('is_correct', true)->count(),
                'wrong_answers' => $attempt->studentAnswers->where('is_correct', false)->count(),
            ];
        });

        return [
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'total_questions' => $totalQuestions,
            ],
            'total_attempts' => $attempts->count(),
            'attempts' => $formattedAttempts,
        ];
    }

    /**
     * Send exam quiz via Telegram.
     */
    public function sendViaTelegram(int $id, ?array $userIds = null): void
    {
        $exam = Exam::with(['category', 'questions'])->findOrFail($id);

        $query = User::where('is_premium', true)
            ->where(function ($query) {
                $query->whereNull('premium_expires_at')
                    ->orWhere('premium_expires_at', '>', now());
            })
            ->whereNotNull('telegram_chat_id')
            ->where('telegram_chat_id', '!=', '');

        if ($userIds && is_array($userIds)) {
            $query->whereIn('id', $userIds);
        }

        $users = $query->get();

        if ($users->isEmpty()) {
            Log::info('No premium users with telegram_chat_id found for exam broadcast.');
            return;
        }

        $message = "<b>🚀 New Quiz Available!</b>\n\n";
        $message .= '📝 <b>Exam Title:</b> ' . $exam->exam_title . "\n";
        $message .= '❓ <b>Questions:</b> ' . $exam->questions()->count() . "\n";
        if ($exam->total_time) {
            $message .= '⏱ <b>Time Limit:</b> ' . $exam->total_time . " minutes\n";
        }
        $message .= '📚 <b>Category:</b> ' . ($exam->category ? ($exam->category->name ?? $exam->category->category_name) : 'N/A') . "\n\n";
        $message .= "<i>Get ahead with our premium challenges!</i>\n";

        $appUrl = config('app.frontend_url') ?? env('NEXT_PUBLIC_FRONTEND_URL') ?? 'https://ofijan.com';
        $message .= "\n<a href=\"{$appUrl}/client/exams/{$exam->id}\">Start Exam Now</a>";

        $successCount = 0;
        foreach ($users as $user) {
            $personalizedMessage = 'Hello <b>' . ($user->name ?? 'Premium Student') . "</b>,\n\n" . $message;
            if ($this->telegramService->sendMessage($user->telegram_chat_id, $personalizedMessage)) {
                $successCount++;
            }
        }

        Log::info("Telegram broadcast sent to {$successCount} premium users for exam #{$exam->id}.");
    }
}
