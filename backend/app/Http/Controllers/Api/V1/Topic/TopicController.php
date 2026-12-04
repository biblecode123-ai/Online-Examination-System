<?php

namespace App\Http\Controllers\Api\V1\Topic;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\TopicResource;
use App\Models\Question;
use App\Models\Topic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TopicController extends BaseController
{
    /**
     * Get topics grouped (e.g., by difficulty or category).
     */
    public function getGrouped(): JsonResponse
    {
        $topics = Topic::all()->groupBy('difficulty_level');

        return $this->successResponse($topics);
    }

    /**
     * Get topics with many questions.
     */
    public function getTopicsWithManyQuestions(Request $request): AnonymousResourceCollection
    {
        $query = Topic::withCount('questions');

        $minQuestions = $request->integer('min_questions', 5);
        $query->having('questions_count', '>=', $minQuestions);

        $topics = $query->orderBy('topic_name', 'asc')
            ->paginate(10); // eager:ok

        return TopicResource::collection($topics);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        try {
            $includes = $request->query('include', '');
            $hasQuestions = $request->boolean('has_questions', false);
            $relations = [];

            if (str_contains($includes, 'questions')) {
                $relations[] = 'questions';
            }

            $query = Topic::query();

            if ($request->has('chapter_id')) {
                $query->where('chapter_id', $request->chapter_id);
            }

            $search = $request->query('search', $request->query('query', ''));
            if ($search) {
                $query->where('topic_name', 'like', '%' . $search . '%')
                      ->orWhere('description', 'like', '%' . $search . '%');
            }

            $query->withCount('questions');

            if ($hasQuestions) {
                $query->has('questions');
            }

            if (! empty($relations)) {
                $query->with($relations);
            }

            $perPage = $request->get('per_page', 15);
            $topics = $query->orderBy('topic_name', 'asc')->paginate($perPage);

            return TopicResource::collection($topics);
        } catch (\Exception $e) {
            \Log::error('TopicController::index error: ' . $e->getMessage());

            $fallbackTopics = Topic::withCount('questions')->orderBy('topic_name', 'asc')->paginate(10);

            return TopicResource::collection($fallbackTopics);
        }
    }

    /**
     * Get topics by chapter.
     */
    public function byChapter(int $chapterId): JsonResponse
    {
        try {
            $hasOrderIndex = \Illuminate\Support\Facades\Schema::hasColumn('topics', 'order_index');

            $query = Topic::where('chapter_id', $chapterId)
                ->withCount('questions')
                ->with('subTopics');

            if ($hasOrderIndex) {
                $query->orderBy('order_index');
            }

            $topics = $query->orderBy('topic_name')
                ->paginate(200);

            return $this->successResponse(TopicResource::collection($topics));
        } catch (\Exception $e) {
            \Log::error('TopicController::byChapter error: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to fetch topics', $e);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'topic_name' => 'required|string|max:255|unique:topics,topic_name',
            'description' => 'nullable|string|max:1000',
            'difficulty_level' => 'nullable|in:beginner,intermediate,advanced',
            'estimated_hours' => 'nullable|integer|min:1|max:1000',
            'prerequisites' => 'nullable|array',
            'learning_objectives' => 'nullable|array',
            'tags' => 'nullable|array',
            'is_active' => 'boolean',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $topic = Topic::create($request->all());

        return $this->createdResponse(new TopicResource($topic));
    }

    /**
     * Display the specified resource.
     */
    public function show($id): JsonResponse
    {
        $topic = Topic::with('questions')->findOrFail($id);

        return $this->successResponse(new TopicResource($topic));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'topic_name' => 'sometimes|required|string|max:255|unique:topics,topic_name,'.$id,
            'description' => 'nullable|string|max:1000',
            'difficulty_level' => 'nullable|in:beginner,intermediate,advanced',
            'estimated_hours' => 'nullable|integer|min:1|max:1000',
            'prerequisites' => 'nullable|array',
            'learning_objectives' => 'nullable|array',
            'tags' => 'nullable|array',
            'is_active' => 'boolean',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $topic = Topic::findOrFail($id);
        $topic->update($request->all());

        return $this->successResponse(new TopicResource($topic));
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): JsonResponse
    {
        $topic = Topic::findOrFail($id);
        $topic->delete();

        return $this->noContentResponse('Topic deleted successfully');
    }

    /**
     * Get topics by difficulty level.
     */
    public function getByDifficulty($difficulty): JsonResponse
    {
        $validator = Validator::make(['difficulty_level' => $difficulty], [
            'difficulty_level' => 'required|in:beginner,intermediate,advanced',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $topics = Topic::has('questions')
            ->where('difficulty_level', $difficulty)
            ->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate(10); // eager:ok

        return $this->successResponse(TopicResource::collection($topics));
    }

    /**
     * Get active topics.
     */
    public function getActive(): AnonymousResourceCollection
    {
        $topics = Topic::has('questions')
            ->where('is_active', true)
            ->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate(10); // eager:ok

        return TopicResource::collection($topics);
    }

    /**
     * Search topics.
     */
    public function search(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
            'category_id' => 'nullable|integer|exists:exam_categories,id',
            'admin' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $searchTerm = $request->input('query');
        $query = Topic::query();

        if (!$request->boolean('admin')) {
            $query = $query->has('questions');
        }

        $query->where(function ($q) use ($searchTerm) {
            $q->where('topic_name', 'like', '%'.$searchTerm.'%')
                ->orWhere('description', 'like', '%'.$searchTerm.'%');
        });

        if ($request->has('category_id')) {
            $query->where('category_id', $request->input('category_id'));
        }

        $perPage = $request->get('per_page', 10);
        $topics = $query->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate($perPage); // eager:ok

        return $this->successResponse(TopicResource::collection($topics));
    }

    /**
     * Get topic statistics.
     */
    public function getStatistics(): JsonResponse
    {
        $totalTopics = Topic::count();
        $activeTopics = Topic::where('is_active', true)->count();
        $totalQuestions = Question::count();

        $topicsByDifficulty = Topic::select('difficulty_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('difficulty_level')
            ->get();

        $topicsBySubject = [];

        $recentTopics = Topic::with('questions')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return $this->successResponse([
            'overview' => [
                'total_topics' => $totalTopics,
                'active_topics' => $activeTopics,
                'total_questions' => $totalQuestions,
            ],
            'topics_by_difficulty' => $topicsByDifficulty,
            'topics_by_subject' => $topicsBySubject,
            'recent_topics' => TopicResource::collection($recentTopics),
        ]);
    }

    /**
     * Get dashboard overview.
     */
    public function getDashboardOverview(): JsonResponse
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

        return $this->successResponse([
            'overview' => [
                'total_topics' => $totalTopics,
                'today_topics' => $todayTopics,
                'active_topics' => $activeTopics,
            ],
            'topics_by_difficulty' => $topicsByDifficulty,
            'recent_topics' => TopicResource::collection($recentTopics),
            'popular_topics' => TopicResource::collection($popularTopics),
        ]);
    }

    /**
     * Activate a topic.
     */
    public function activate($id): JsonResponse
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $topic = Topic::findOrFail($id);
        $topic->is_active = true;
        $topic->save();

        return $this->successResponse(
            new TopicResource($topic),
            'Topic activated successfully'
        );
    }

    /**
     * Deactivate a topic.
     */
    public function deactivate($id): JsonResponse
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $topic = Topic::findOrFail($id);
        $topic->is_active = false;
        $topic->save();

        return $this->successResponse(
            new TopicResource($topic),
            'Topic deactivated successfully'
        );
    }

    /**
     * Get topics overview for admin dashboard.
     */
    public function getAdminTopicsOverview(Request $request): JsonResponse
    {
        $search = $request->query('search', '');
        $perPage = $request->query('per_page', 10);

        $query = Topic::has('questions')
            ->withCount('questions')
            ->withCount(['questions as exams_count' => function ($query) {
                $query->select(DB::raw('COUNT(DISTINCT exam_id)'));
            }]);

        if ($search) {
            $query->where('topic_name', 'like', '%'.$search.'%');
        }

        $topics = $query->orderBy('topic_name', 'asc')->paginate($perPage); // eager:ok

        $formattedTopics = collect($topics->items())->map(function ($topic) {
            return [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'questions_count' => $topic->questions_count,
                'exams_count' => $topic->exams_count ?? 0,
                'is_active' => $topic->is_active,
            ];
        });

        return $this->successResponse([
            'data' => $formattedTopics,
            'pagination' => [
                'current_page' => $topics->currentPage(),
                'per_page' => $topics->perPage(),
                'total' => $topics->total(),
                'last_page' => $topics->lastPage(),
            ],
        ]);
    }

    /**
     * Get topics with question count (CORE FEATURE).
     */
    public function withQuestionCount(): JsonResponse
    {
        $topics = Topic::withCount('questions')
            ->orderBy('questions_count', 'desc')
            ->get()
            ->map(function ($topic) {
                return [
                    'id' => $topic->id,
                    'name' => $topic->topic_name,
                    'questions_count' => $topic->questions_count,
                ];
            });

        return $this->successResponse($topics);
    }

    /**
     * Get topics with questions count.
     */
    public function withQuestionsCount(Request $request): JsonResponse
    {
        $search = $request->query('search', '');
        $sortBy = $request->query('sort_by', 'questions_count');
        $sortOrder = $request->query('sort_order', 'desc');
        $perPage = $request->query('per_page', 10);

        $query = Topic::has('questions')
            ->withCount('questions')
            ->withCount(['questions as exams_count' => function ($query) {
                $query->select(DB::raw('COUNT(DISTINCT exam_id)'));
            }]);

        if ($search) {
            $query->where('topic_name', 'like', '%'.$search.'%');
        }

        $validSortColumns = ['questions_count', 'topic_name', 'created_at'];
        if (in_array($sortBy, $validSortColumns)) {
            $query->orderBy($sortBy, $sortOrder === 'asc' ? 'asc' : 'desc');
        } else {
            $query->orderBy('questions_count', 'desc');
        }

        $topics = $query->paginate($perPage); // eager:ok

        $formattedTopics = collect($topics->items())->map(function ($topic) {
            return [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'questions_count' => $topic->questions_count ?? 0,
                'exams_count' => $topic->exams_count ?? 0,
                'created_at' => $topic->created_at,
            ];
        });

        return $this->successResponse([
            'data' => $formattedTopics,
            'meta' => [
                'current_page' => $topics->currentPage(),
                'per_page' => $topics->perPage(),
                'total' => $topics->total(),
                'last_page' => $topics->lastPage(),
                'next_page_url' => $topics->nextPageUrl(),
                'prev_page_url' => $topics->previousPageUrl(),
            ],
        ]);
    }

    /**
     * Get topics by tags.
     */
    public function getByTags(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'tags' => 'required|array',
            'tags.*' => 'string|max:50',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $topics = Topic::has('questions')
            ->whereJsonContains('tags', $request->tags)
            ->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate(10); // eager:ok

        return $this->successResponse(TopicResource::collection($topics));
    }

    /**
     * Get topic with detailed analytics.
     */
    public function getWithAnalytics($id): JsonResponse
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $topic = Topic::with('questions')
            ->withCount('questions')
            ->findOrFail($id);

        $questionDifficultyDistribution = Question::where('topic_id', $id)
            ->select('difficulty_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('difficulty_level')
            ->get();

        return $this->successResponse([
            'topic' => new TopicResource($topic),
            'analytics' => [
                'question_count' => $topic->questions_count,
                'question_difficulty_distribution' => $questionDifficultyDistribution,
                'estimated_completion_time' => $topic->estimated_hours ?? 'Not specified',
                'difficulty_level' => $topic->difficulty_level ?? 'Not specified',
            ],
        ]);
    }

    /**
     * Get approved questions for a specific topic (for students).
     */
    public function getApprovedQuestions($id): JsonResponse
    {
        $topic = Topic::findOrFail($id);

        $questions = Question::where('topic_id', $id)
            ->where('approved', true)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->successResponse([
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
        ]);
    }

    /**
     * Get questions by topic and difficulty level.
     */
    public function getQuestionsByDifficulty($id, $difficulty): JsonResponse
    {
        $topic = Topic::findOrFail($id);

        $validator = Validator::make(['difficulty' => $difficulty], [
            'difficulty' => 'required|in:beginner,intermediate,advanced',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $questions = Question::where('topic_id', $id)
            ->where('difficulty_level', $difficulty)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->successResponse([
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
        ]);
    }

    /**
     * Get all questions for a specific topic.
     */
    public function getQuestions($id): JsonResponse
    {
        $topic = Topic::findOrFail($id);

        $questions = Question::where('topic_id', $id)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->successResponse([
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
        ]);
    }

    /**
     * Create an exam from a topic's questions.
     */
    public function createExamFromTopic(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'topic_id' => 'required|exists:topics,id',
            'limit' => 'nullable|integer|min:1',
            'category_id' => 'required|exists:exam_categories,id',
            'department_id' => 'required|exists:departments,id',
            'password' => 'nullable|string|min:4',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $topic = Topic::findOrFail($request->topic_id);
        $category = \App\Models\ExamCategory::findOrFail($request->category_id);

        if ($category->is_real_exam && empty($request->password)) {
            return $this->errorResponse('Real exam categories require a password.', 422);
        }

        $questionsQuery = $topic->questions()->where('approved', true);

        if ($request->has('limit')) {
            $questionsQuery->inRandomOrder()->limit($request->limit);
        }

        $questions = $questionsQuery->get();

        if ($questions->isEmpty()) {
            return $this->errorResponse('No approved questions found for this topic', 400);
        }

        $exam = \App\Models\Exam::create([
            'exam_title' => $topic->topic_name,
            'description' => "Exam generated from topic: {$topic->topic_name}",
            'category_id' => $request->category_id,
            'department_id' => $request->department_id,
            'password' => $request->password,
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

        return $this->createdResponse([
            'exam' => $exam->load('questions'),
            'questions_count' => $questions->count(),
        ], 'Exam created successfully from topic');
    }
}
