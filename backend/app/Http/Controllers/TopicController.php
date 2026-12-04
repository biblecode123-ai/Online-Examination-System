<?php

namespace App\Http\Controllers;

use App\Http\Resources\TopicResource;
use App\Models\Question;
use App\Models\Topic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

class TopicController extends Controller
{
    /**
     * Get topics grouped (e.g., by difficulty or category).
     */
    public function getGrouped(Request $request)
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $topics = Topic::orderBy('topic_name', 'asc')->paginate($perPage)->getCollection()->groupBy('difficulty_level'); // eager:ok
        return response()->json([
            'success' => true,
            'data' => $topics
        ]);
    }

    /**
     * Get topics with many questions.
     */
    public function getTopicsWithManyQuestions(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $query = Topic::withCount('questions');

        // Filter by minimum question count
        $minQuestions = $request->integer('min_questions', 5);
        $query->having('questions_count', '>=', $minQuestions);

        $topics = $query->orderBy('topic_name', 'asc')
            ->paginate(10); // eager:ok

        return TopicResource::collection($topics);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        try {
            $includes = $request->query('include', '');
            $hasQuestions = $request->boolean('has_questions', false);
            $relations = [];

            // Backward compatibility: allow clients to include questions
            if (str_contains($includes, 'questions')) {
                $relations[] = 'questions';
            }

            $query = Topic::query();
            
            // Search support
            $search = $request->query('search', $request->query('query', ''));
            if ($search) {
                $query->where('topic_name', 'like', '%' . $search . '%')
                      ->orWhere('description', 'like', '%' . $search . '%');
            }

            // Always include question count for the dashboard
            $query->withCount('questions');
            
            // Only filter by questions if explicitly requested
            if ($hasQuestions) {
                $query->has('questions');
            }

            if (! empty($relations)) {
                $query->with($relations);
            }

            // Increase pagination for dashboard visibility
            $perPage = $request->get('per_page', 15);
            $topics = $query->orderBy('topic_name', 'asc')->paginate($perPage);

            return TopicResource::collection($topics);
        } catch (\Exception $e) {
            Log::error('TopicController::index error: ' . $e->getMessage());
            
            // Fail-safe fallback: return basic topics with counts
            $fallbackTopics = Topic::withCount('questions')->orderBy('topic_name', 'asc')->paginate(10);
            return TopicResource::collection($fallbackTopics);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): TopicResource|\Illuminate\Http\JsonResponse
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
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topic = Topic::create($request->all());

        return new TopicResource($topic);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     */
    public function show($id): TopicResource
    {
        $topic = Topic::with('questions.options')->findOrFail($id);

        return new TopicResource($topic);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): TopicResource|\Illuminate\Http\JsonResponse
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
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topic = Topic::findOrFail($id);
        $topic->update($request->all());

        return new TopicResource($topic);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy($id): \Illuminate\Http\JsonResponse
    {
        $topic = Topic::findOrFail($id);
        $topic->delete();

        return response()->json(['message' => 'Topic deleted successfully']);
    }

    /**
     * Get topics by difficulty level.
     *
     * @param  string  $difficulty
     */
    public function getByDifficulty($difficulty): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['difficulty_level' => $difficulty], [
            'difficulty_level' => 'required|in:beginner,intermediate,advanced',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topics = Topic::has('questions')
            ->where('difficulty_level', $difficulty)
            ->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate(10); // eager:ok

        return TopicResource::collection($topics);
    }

    /**
     * Get active topics.
     */
    public function getActive(): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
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
    public function search(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
            'category_id' => 'nullable|integer|exists:exam_categories,id',
            'admin' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $searchTerm = $request->input('query');
        $query = Topic::query();

        // If not admin, only show topics with questions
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

        return TopicResource::collection($topics);
    }

    /**
     * Get topic statistics.
     */
    public function getStatistics(): \Illuminate\Http\JsonResponse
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

        return response()->json([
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
    public function getDashboardOverview(): \Illuminate\Http\JsonResponse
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

        return response()->json([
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
     *
     * @param  int  $id
     */
    public function activate($id): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topic = Topic::findOrFail($id);
        $topic->is_active = true;
        $topic->save();

        return response()->json([
            'message' => 'Topic activated successfully',
            'topic' => new TopicResource($topic),
        ]);
    }

    /**
     * Deactivate a topic.
     *
     * @param  int  $id
     */
    public function deactivate($id): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topic = Topic::findOrFail($id);
        $topic->is_active = false;
        $topic->save();

        return response()->json([
            'message' => 'Topic deactivated successfully',
            'topic' => new TopicResource($topic),
        ]);
    }

    /**
     * Get topics overview for admin dashboard.
     * Returns topics with question and exam counts.
     */
    public function getAdminTopicsOverview(Request $request): \Illuminate\Http\JsonResponse
    {
        $search = $request->query('search', '');
        $perPage = $request->query('per_page', 10);

        // Get topics with question counts - only topics that HAVE questions
        $query = Topic::has('questions')
            ->withCount('questions')
            ->withCount(['questions as exams_count' => function ($query) {
                $query->select(\DB::raw('COUNT(DISTINCT exam_id)'));
            }]);

        if ($search) {
            $query->where('topic_name', 'like', '%'.$search.'%');
        }

        $topics = $query->orderBy('topic_name', 'asc')->paginate($perPage); // eager:ok

        // Format for admin dashboard table
        $formattedTopics = collect($topics->items())->map(function ($topic) {
            return [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'questions_count' => $topic->questions_count,
                'exams_count' => $topic->exams_count ?? 0,
                'is_active' => $topic->is_active,
            ];
        });

        return response()->json([
            'success' => true,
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
     * Only includes topics that have questions.
     * Sorted by questions_count DESC.
     */
    public function withQuestionCount(Request $request): \Illuminate\Http\JsonResponse
    {
        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $topics = Topic::withCount('questions')
            ->orderBy('questions_count', 'desc')
            ->paginate($perPage) // eager:ok
            ->map(function($topic) {
                return [
                    'id' => $topic->id,
                    'name' => $topic->topic_name,
                    'questions_count' => $topic->questions_count
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $topics,
        ]);
    }

    /**
     * Get topics with questions count.
     */
    public function withQuestionsCount(Request $request): \Illuminate\Http\JsonResponse
    {
        $search = $request->query('search', '');
        $sortBy = $request->query('sort_by', 'questions_count');
        $sortOrder = $request->query('sort_order', 'desc');
        $perPage = $request->query('per_page', 10);

        // Get topics that have questions, with counts
        $query = Topic::has('questions')
            ->withCount('questions')
            ->withCount(['questions as exams_count' => function ($query) {
                // Count unique exams associated with questions in this topic
                $query->select(\DB::raw('COUNT(DISTINCT exam_id)'));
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

        // Format data for admin dashboard
        $formattedTopics = collect($topics->items())->map(function ($topic) {
            return [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'questions_count' => $topic->questions_count ?? 0,
                'exams_count' => $topic->exams_count ?? 0,
                'created_at' => $topic->created_at,
            ];
        });

        return response()->json([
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
    public function getByTags(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'tags' => 'required|array',
            'tags.*' => 'string|max:50',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topics = Topic::has('questions')
            ->whereJsonContains('tags', $request->tags)
            ->withCount('questions')
            ->orderBy('topic_name', 'asc')
            ->paginate(10); // eager:ok

        return TopicResource::collection($topics);
    }

    /**
     * Get topic with detailed analytics.
     *
     * @param  int  $id
     */
    public function getWithAnalytics($id): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topic = Topic::with('questions')
            ->withCount('questions')
            ->findOrFail($id);

        // Get question difficulty distribution
        $questionDifficultyDistribution = Question::where('topic_id', $id)
            ->select('difficulty_level')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('difficulty_level')
            ->get();

        return response()->json([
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
     *
     * @param  int  $id
     */
    public function getApprovedQuestions($id): \Illuminate\Http\JsonResponse
    {
        $topic = Topic::findOrFail($id);

        $questions = Question::where('topic_id', $id)
            ->where('approved', true)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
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
     *
     * @param  int  $id
     * @param  string  $difficulty
     */
    public function getQuestionsByDifficulty($id, $difficulty): \Illuminate\Http\JsonResponse
    {
        $topic = Topic::findOrFail($id);

        $validator = Validator::make(['difficulty' => $difficulty], [
            'difficulty' => 'required|in:beginner,intermediate,advanced',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $questions = Question::where('topic_id', $id)
            ->where('difficulty_level', $difficulty)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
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
     *
     * @param  int  $id
     */
    public function getQuestions($id): \Illuminate\Http\JsonResponse
    {
        $topic = Topic::findOrFail($id);

        $questions = Question::where('topic_id', $id)
            ->with(['options', 'topic'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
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
     *
     * @param  int  $id
     */
    public function createExamFromTopic(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'topic_id' => 'required|exists:topics,id',
            'limit' => 'nullable|integer|min:1',
            'category_id' => 'required|exists:exam_categories,id',
            'department_id' => 'required|exists:departments,id',
            'password' => 'nullable|string|min:4',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topic = Topic::findOrFail($request->topic_id);
        $category = \App\Models\ExamCategory::findOrFail($request->category_id);

        // Logic: only real exam category must have a password
        if ($category->is_real_exam && empty($request->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Real exam categories require a password.'
            ], 422);
        }

        $questionsQuery = $topic->questions()->where('approved', true);

        if ($request->has('limit')) {
            $questionsQuery->inRandomOrder()->limit($request->limit);
        }

        $questions = $questionsQuery->get();

        if ($questions->isEmpty()) {
            return response()->json(['error' => 'No approved questions found for this topic'], 400);
        }

        // Create a new exam: title = topic name (MANDATORY)
        $exam = \App\Models\Exam::create([
            'exam_title' => $topic->topic_name,
            'description' => "Exam generated from topic: {$topic->topic_name}",
            'category_id' => $request->category_id,
            'department_id' => $request->department_id,
            'password' => $request->password,
            'total_time' => 30, // Default 30 mins
            'is_active' => true,
            'created_by' => auth()->id() ?? 1,
        ]);

        // Attach questions to exam using many-to-many relationship
        $attachData = [];
        foreach ($questions as $index => $question) {
            $attachData[$question->id] = [
                'order_number' => $index + 1,
                'points' => 1
            ];
        }

        $exam->questions()->attach($attachData);

        return response()->json([
            'message' => 'Exam created successfully from topic',
            'exam' => $exam->load('questions'),
            'questions_count' => $questions->count(),
        ], 201);
    }
}
