<?php

namespace App\Services\Topic;

use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\Question;
use App\Models\Topic;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TopicService
{
    /**
     * Get all topics grouped by difficulty.
     */
    public function getGrouped()
    {
        return Topic::all()->groupBy('difficulty_level');
    }

    /**
     * Get paginated topics with search, filtering, and question counts.
     */
    public function getPaginated(array $filters = []): LengthAwarePaginator
    {
        $search = $filters['search'] ?? '';
        $perPage = $filters['per_page'] ?? 15;
        $hasQuestions = $filters['has_questions'] ?? false;

        $query = Topic::query();

        if ($search) {
            $query->where('topic_name', 'like', '%' . $search . '%')
                ->orWhere('description', 'like', '%' . $search . '%');
        }

        $query->withCount('questions');

        if ($hasQuestions) {
            $query->has('questions');
        }

        return $query->orderBy('topic_name', 'asc')->paginate($perPage);
    }

    /**
     * Get topics with many questions.
     */
    public function getTopicsWithManyQuestions(int $minQuestions = 5, int $perPage = 10): LengthAwarePaginator
    {
        return Topic::withCount('questions')
            ->having('questions_count', '>=', $minQuestions)
            ->orderBy('topic_name', 'asc')
            ->paginate($perPage);
    }

    /**
     * Get a single topic with questions.
     */
    public function findById(int $id): Topic
    {
        return Topic::with('questions')->findOrFail($id);
    }

    /**
     * Create a new topic.
     */
    public function create(array $data): Topic
    {
        return Topic::create($data);
    }

    /**
     * Update a topic.
     */
    public function update(int $id, array $data): Topic
    {
        $topic = Topic::findOrFail($id);
        $topic->update($data);

        return $topic;
    }

    /**
     * Delete a topic.
     */
    public function delete(int $id): bool
    {
        $topic = Topic::findOrFail($id);

        return $topic->delete();
    }

    /**
     * Get topics by difficulty level.
     */
    public function getByDifficulty(string $difficulty, int $perPage = 10): LengthAwarePaginator
    {
        return Topic::has('questions')
            ->where('difficulty_level', $difficulty)
            ->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate($perPage);
    }

    /**
     * Get active topics.
     */
    public function getActive(int $perPage = 10): LengthAwarePaginator
    {
        return Topic::has('questions')
            ->where('is_active', true)
            ->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate($perPage);
    }

    /**
     * Search topics.
     */
    public function search(string $query, ?int $categoryId = null, bool $isAdmin = false, int $perPage = 10): LengthAwarePaginator
    {
        $topicQuery = Topic::query();

        if (!$isAdmin) {
            $topicQuery->has('questions');
        }

        $topicQuery->where(function ($q) use ($query) {
            $q->where('topic_name', 'like', '%' . $query . '%')
                ->orWhere('description', 'like', '%' . $query . '%');
        });

        if ($categoryId) {
            $topicQuery->where('category_id', $categoryId);
        }

        return $topicQuery->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate($perPage);
    }

    /**
     * Get topic statistics.
     */
    public function getStatistics(): array
    {
        $totalTopics = Topic::count();
        $activeTopics = Topic::where('is_active', true)->count();
        $totalQuestions = Question::count();

        $topicsByDifficulty = Topic::select('difficulty_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('difficulty_level')
            ->get();

        $recentTopics = Topic::with('questions')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return [
            'overview' => [
                'total_topics' => $totalTopics,
                'active_topics' => $activeTopics,
                'total_questions' => $totalQuestions,
            ],
            'topics_by_difficulty' => $topicsByDifficulty,
            'recent_topics' => $recentTopics,
        ];
    }

    /**
     * Get dashboard overview for topics.
     */
    public function getDashboardOverview(): array
    {
        $totalTopics = Topic::count();
        $todayTopics = Topic::whereDate('created_at', today())->count();
        $activeTopics = Topic::where('is_active', true)->count();

        $topicsByDifficulty = Topic::select('difficulty_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('difficulty_level')
            ->get();

        $recentTopics = Topic::with(['questions'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $popularTopics = Topic::with('questions')
            ->withCount('questions')
            ->orderBy('questions_count', 'desc')
            ->limit(5)
            ->get();

        return [
            'overview' => [
                'total_topics' => $totalTopics,
                'today_topics' => $todayTopics,
                'active_topics' => $activeTopics,
            ],
            'topics_by_difficulty' => $topicsByDifficulty,
            'recent_topics' => $recentTopics,
            'popular_topics' => $popularTopics,
        ];
    }

    /**
     * Activate a topic.
     */
    public function activate(int $id): Topic
    {
        $topic = Topic::findOrFail($id);
        $topic->update(['is_active' => true]);

        return $topic;
    }

    /**
     * Deactivate a topic.
     */
    public function deactivate(int $id): Topic
    {
        $topic = Topic::findOrFail($id);
        $topic->update(['is_active' => false]);

        return $topic;
    }

    /**
     * Get topics overview for admin dashboard.
     */
    public function getAdminTopicsOverview(string $search = '', int $perPage = 10): LengthAwarePaginator
    {
        $query = Topic::has('questions')
            ->withCount('questions')
            ->withCount(['questions as exams_count' => function ($query) {
                $query->select(\DB::raw('COUNT(DISTINCT exam_id)'));
            }]);

        if ($search) {
            $query->where('topic_name', 'like', '%' . $search . '%');
        }

        return $query->orderBy('topic_name', 'asc')->paginate($perPage);
    }

    /**
     * Get topics with question count.
     */
    public function withQuestionCount()
    {
        return Topic::withCount('questions')
            ->orderBy('questions_count', 'desc')
            ->get()
            ->map(function ($topic) {
                return [
                    'id' => $topic->id,
                    'name' => $topic->topic_name,
                    'questions_count' => $topic->questions_count,
                ];
            });
    }

    /**
     * Get topics with questions count and exam counts.
     */
    public function withQuestionsCount(array $filters = []): array
    {
        $search = $filters['search'] ?? '';
        $sortBy = $filters['sort_by'] ?? 'questions_count';
        $sortOrder = $filters['sort_order'] ?? 'desc';
        $perPage = $filters['per_page'] ?? 10;

        $query = Topic::has('questions')
            ->withCount('questions')
            ->withCount(['questions as exams_count' => function ($query) {
                $query->select(\DB::raw('COUNT(DISTINCT exam_id)'));
            }]);

        if ($search) {
            $query->where('topic_name', 'like', '%' . $search . '%');
        }

        $validSortColumns = ['questions_count', 'topic_name', 'created_at'];
        if (in_array($sortBy, $validSortColumns)) {
            $query->orderBy($sortBy, $sortOrder === 'asc' ? 'asc' : 'desc');
        } else {
            $query->orderBy('questions_count', 'desc');
        }

        $topics = $query->paginate($perPage);

        $formattedTopics = collect($topics->items())->map(function ($topic) {
            return [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'questions_count' => $topic->questions_count ?? 0,
                'exams_count' => $topic->exams_count ?? 0,
                'created_at' => $topic->created_at,
            ];
        });

        return [
            'data' => $formattedTopics,
            'meta' => [
                'current_page' => $topics->currentPage(),
                'per_page' => $topics->perPage(),
                'total' => $topics->total(),
                'last_page' => $topics->lastPage(),
                'next_page_url' => $topics->nextPageUrl(),
                'prev_page_url' => $topics->previousPageUrl(),
            ],
        ];
    }

    /**
     * Get topics by tags.
     */
    public function getByTags(array $tags, int $perPage = 10): LengthAwarePaginator
    {
        return Topic::has('questions')
            ->whereJsonContains('tags', $tags)
            ->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate($perPage);
    }

    /**
     * Get topic with detailed analytics.
     */
    public function getWithAnalytics(int $id): array
    {
        $topic = Topic::with('questions')
            ->withCount('questions')
            ->findOrFail($id);

        $questionDifficultyDistribution = Question::where('topic_id', $id)
            ->select('difficulty_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('difficulty_level')
            ->get();

        return [
            'topic' => $topic,
            'analytics' => [
                'question_count' => $topic->questions_count,
                'question_difficulty_distribution' => $questionDifficultyDistribution,
                'estimated_completion_time' => $topic->estimated_hours ?? 'Not specified',
                'difficulty_level' => $topic->difficulty_level ?? 'Not specified',
            ],
        ];
    }

    /**
     * Get approved questions for a topic.
     */
    public function getApprovedQuestions(int $id, int $perPage = 10): array
    {
        $topic = Topic::findOrFail($id);

        $questions = Question::where('topic_id', $id)
            ->where('approved', true)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return [
            'topic' => [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
            ],
            'questions' => $questions->items(),
            'question_count' => $questions->total(),
            'pagination' => [
                'current_page' => $questions->currentPage(),
                'last_page' => $questions->lastPage(),
                'per_page' => $questions->perPage(),
                'total' => $questions->total(),
            ],
        ];
    }

    /**
     * Get questions by topic and difficulty.
     */
    public function getQuestionsByDifficulty(int $topicId, string $difficulty, int $perPage = 10): array
    {
        $topic = Topic::findOrFail($topicId);

        $questions = Question::where('topic_id', $topicId)
            ->where('difficulty_level', $difficulty)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return [
            'topic' => [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
            ],
            'difficulty' => $difficulty,
            'questions' => $questions->items(),
            'question_count' => $questions->total(),
            'pagination' => [
                'current_page' => $questions->currentPage(),
                'last_page' => $questions->lastPage(),
                'per_page' => $questions->perPage(),
                'total' => $questions->total(),
            ],
        ];
    }

    /**
     * Get all questions for a topic.
     */
    public function getQuestions(int $topicId, int $perPage = 10): array
    {
        $topic = Topic::findOrFail($topicId);

        $questions = Question::where('topic_id', $topicId)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return [
            'topic' => [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
            ],
            'questions' => $questions->items(),
            'question_count' => $questions->total(),
            'pagination' => [
                'current_page' => $questions->currentPage(),
                'last_page' => $questions->lastPage(),
                'per_page' => $questions->perPage(),
                'total' => $questions->total(),
            ],
        ];
    }

    /**
     * Create an exam from a topic's questions.
     */
    public function createExamFromTopic(array $data): Exam
    {
        $topic = Topic::findOrFail($data['topic_id']);
        $category = ExamCategory::findOrFail($data['category_id']);

        if ($category->is_real_exam && empty($data['password'])) {
            throw new \InvalidArgumentException('Real exam categories require a password.');
        }

        $questionsQuery = $topic->questions()->where('approved', true);

        if (!empty($data['limit'])) {
            $questionsQuery->inRandomOrder()->limit($data['limit']);
        }

        $questions = $questionsQuery->get();

        if ($questions->isEmpty()) {
            throw new \InvalidArgumentException('No approved questions found for this topic.');
        }

        $exam = Exam::create([
            'exam_title' => $topic->topic_name,
            'description' => "Exam generated from topic: {$topic->topic_name}",
            'category_id' => $data['category_id'],
            'department_id' => $data['department_id'] ?? null,
            'password' => $data['password'] ?? null,
            'total_time' => 30,
            'is_active' => true,
            'created_by' => auth()->id() ?? 1,
        ]);

        $attachData = [];
        foreach ($questions as $index => $question) {
            $attachData[$question->id] = [
                'order_number' => $index + 1,
                'points' => 1,
            ];
        }

        $exam->questions()->attach($attachData);

        return $exam->load('questions');
    }
}
