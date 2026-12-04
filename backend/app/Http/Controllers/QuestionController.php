<?php

namespace App\Http\Controllers;

use App\Http\Resources\QuestionResource;
use App\Models\Exam;
use App\Models\MatchingPair;
use App\Models\Milestone;
use App\Models\Question;
use App\Models\QuestionImage;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Services\AIAutoFillService;
use App\Services\QuestionImprovementService;
use App\Services\ImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class QuestionController extends Controller
{
    protected $imageService;
    protected AIAutoFillService $aiAutoFillService;
    protected QuestionImprovementService $questionImprovementService;

    public function __construct(ImageService $imageService, AIAutoFillService $aiAutoFillService, QuestionImprovementService $questionImprovementService)
    {
        $this->imageService = $imageService;
        $this->aiAutoFillService = $aiAutoFillService;
        $this->questionImprovementService = $questionImprovementService;
    }

    /**
     * Get questions by exam ID.
     */
    public function indexByExam(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        try {
            $exam = Exam::find($id);

            if (!$exam) {
                return response()->json(['message' => 'Exam not found'], 404);
            }

            // ── ACCESS: this endpoint carries full solution data (answer,
            // explanation, is_correct), so it obeys the same gate as every
            // other question payload: other departments are refused and only
            // the questions this requester may open are returned — locked
            // ones can never leak their keys.
            $decision = \App\Services\Exam\ExamAccessService::decide($request, $exam);

            if (! $decision->allowed) {
                return response()->json($decision->denialPayload(), 403);
            }

            $allowedIds = \App\Services\Exam\ExamAccessService::restrict(
                $decision,
                \App\Services\Exam\ExamAccessService::orderedQuestionIds($exam)
            );
            $position = array_flip($allowedIds);

            $questions = $exam->questions()->with(['options', 'topic'])
                ->whereIn('questions.id', $allowedIds)
                ->get()
                ->sortBy(fn ($question) => $position[$question->id] ?? PHP_INT_MAX)
                ->values();

            return response()->json(
                $questions->map(function ($question) use ($exam) {
                    return [
                        'id' => $question->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'topic_id' => $question->topic_id,
                        'answer' => $question->answer,
                        'points' => $question->pivot->points ?? 1,
                        'order_number' => $question->pivot->order_number ?? 0,
                        'exam_id' => $exam->id,
                        'explanation' => $question->explanation,
                        'options' => $question->options ? $question->options->map(function ($option) {
                            return [
                                'id' => $option->id,
                                'option_text' => $option->option_text,
                                'is_correct' => $option->is_correct,
                            ];
                        }) : [],
                        'topic' => $question->topic ? [
                            'id' => $question->topic->id,
                            'topic_name' => $question->topic->topic_name,
                        ] : null,
                    ];
                })
            );
        } catch (\Throwable $e) {
            Log::error('Error fetching questions by exam: ' . $e->getMessage(), [
                'exam_id' => $id,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Failed to fetch questions',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $query = Question::query();
            
            // NEW: Support curriculum hierarchy filters with resolution logic
            if ($request->has('course_id')) {
                $courseId = $request->input('course_id');
                // Resolve to chapters → topics → sub_topics
                $chapterIds = \App\Models\Chapter::where('course_id', $courseId)->pluck('id');
                $topicIds = \App\Models\Topic::whereIn('chapter_id', $chapterIds)->pluck('id');
                $subTopicIds = \App\Models\SubTopic::whereIn('topic_id', $topicIds)->pluck('id');
                $query->whereIn('sub_topic_id', $subTopicIds);
            }
            
            if ($request->has('chapter_id')) {
                $chapterId = $request->input('chapter_id');
                // Resolve to topics → sub_topics
                $topicIds = \App\Models\Topic::where('chapter_id', $chapterId)->pluck('id');
                $subTopicIds = \App\Models\SubTopic::whereIn('topic_id', $topicIds)->pluck('id');
                $query->whereIn('sub_topic_id', $subTopicIds);
            }
            
            if ($request->has('topic_id')) {
                $topicId = $request->input('topic_id');
                // Resolve to sub_topics
                $subTopicIds = \App\Models\SubTopic::where('topic_id', $topicId)->pluck('id');
                $query->whereIn('sub_topic_id', $subTopicIds);
            }
            
            if ($request->has('sub_topic_id')) {
                $query->where('sub_topic_id', $request->input('sub_topic_id'));
            }
            
            // NEW: Support new filters
            if ($request->has('domain')) {
                $query->where('domain', $request->input('domain'));
            }
            
            if ($request->has('difficulty')) {
                $query->where('difficulty', $request->input('difficulty'));
            }
            
            if ($request->has('question_type')) {
                $query->where('question_type', $request->input('question_type'));
            }
            
            // Search filter
            if ($request->has('search')) {
                $searchTerm = $request->input('search');
                $query->where('question_text', 'like', "%{$searchTerm}%");
            }
            
            // NEW: Eager loading to prevent N+1 queries
            $query->with([
                'subTopic.topic.chapter.course', // Full curriculum hierarchy
                'exam',
                'topic',
                'course',
                'chapter',
                'options',
                'matchingPairs',
                'createdBy',
            ]);
            
            // Server-side pagination
            $perPage = $request->input('limit', 20);
            $page = $request->input('page', 1);
            
            $questions = $query->orderBy('created_at', 'desc')->paginate($perPage, ['*'], 'page', $page);
            
            return response()->json([
                'data' => $questions->items(),
                'meta' => [
                    'current_page' => $questions->currentPage(),
                    'per_page' => $questions->perPage(),
                    'total' => $questions->total(),
                    'last_page' => $questions->lastPage(),
                ],
            ]);
        } catch (\Throwable $e) {
            \Log::error('QuestionController::index error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load questions',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): QuestionResource|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_text' => 'required|string',
            'question_image' => 'nullable|string',
            'question_type' => 'required|in:multiple_choice,true_false,matching,essay,blank,image',
            'topic_id' => 'nullable|exists:topics,id',
            'exam_id' => 'nullable|exists:exams,id',
            'domain' => 'nullable|in:cognitive,affective,psychomotor',
            'knowledge_domain' => 'nullable|string|in:cognitive,affective,psychomotor',
            'difficulty' => 'nullable|string|in:easy,medium,hard',
            'explanation' => 'nullable|string',
            'answer' => 'nullable|string',
            'course_id' => 'nullable|integer|exists:courses,id',
            'chapter_id' => 'nullable|integer|exists:chapters,id',
            'sub_topic_id' => 'nullable|integer|exists:sub_topics,id',
            'bloom_level' => 'nullable|in:remember,understand,apply,analyze,evaluate,create',
            'passage_id' => [
                'nullable',
                'integer',
                // Only validate existence if the passages table exists (safe before migration)
                function ($attribute, $value, $fail) {
                    if ($value && \Illuminate\Support\Facades\Schema::hasTable('passages')) {
                        if (!\App\Models\Passage::find($value)) {
                            $fail('The selected passage does not exist.');
                        }
                    }
                },
            ],
            'topic' => 'nullable|string',
            'points' => 'nullable|integer|min:1',
            'created_by' => 'sometimes|nullable|exists:users,id',
            'approved' => 'nullable|boolean',
            'images' => 'nullable|array',
            'images.*' => 'nullable|image|max:5120|mimes:jpg,jpeg,png,gif,webp,svg',
            'matching_pairs' => 'nullable|array',
            'matching_pairs.*.left_item' => 'required_with:matching_pairs|string',
            'matching_pairs.*.right_item' => 'required_with:matching_pairs|string',
            'options' => 'nullable|array',
            'options.*.option_text' => 'required_with:options|string',
            'options.*.is_correct' => 'required_with:options|boolean',
        ]);

        if ($validator->fails()) {
            Log::error('VAL_FAIL QuestionController::store: '.json_encode($validator->errors()));

            return response()->json(['errors' => $validator->errors()], 422);
        }

        try {
            return \Illuminate\Support\Facades\DB::transaction(function () use ($request) {
                $questionData = $request->except(['images', 'topic', 'matching_pairs', 'options']);

                // Handle base64 question_image
                if (isset($questionData['question_image']) && strpos($questionData['question_image'], 'data:image') === 0) {
                    try {
                        $image_parts = explode(';base64,', $questionData['question_image']);
                        $image_type_aux = explode('image/', $image_parts[0]);
                        $image_type = $image_type_aux[1];
                        $image_base64 = base64_decode($image_parts[1]);
                        $fileName = 'questions/'.uniqid().'.'.$image_type;
                        \Illuminate\Support\Facades\Storage::disk('public')->put($fileName, $image_base64);
                        $questionData['question_image'] = $fileName;
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to decode base64 image on store: '.$e->getMessage());
                        unset($questionData['question_image']);
                    }
                }

                // Auto-set created_by from the authenticated user if not provided
                if (empty($questionData['created_by']) && $request->user()) {
                    $questionData['created_by'] = $request->user()->id;
                }

                // Set order_number if not provided
                if (! isset($questionData['order_number']) && isset($questionData['exam_id'])) {
                    $questionData['order_number'] = DB::table('exam_questions')
                        ->where('exam_id', $questionData['exam_id'])
                        ->max('order_number') + 1;
                }

                // Resolve a topic so every question is always linked to a valid topic_id.
                // The QuestionObserver requires a topic_id; the frontend may send a numeric
                // topic_id, a topic name string (topic / topic_name), or nothing at all.
                if (empty($questionData['topic_id'])) {
                    $topicName = trim((string) ($request->input('topic') ?? $request->input('topic_name') ?? ''));
                    if ($topicName !== '') {
                        $topic = \App\Models\Topic::firstOrCreate(
                            ['topic_name' => $topicName],
                            ['subject' => null, 'description' => null, 'is_active' => true]
                        );
                        $questionData['topic_id'] = $topic->id;
                    }
                }

                if (empty($questionData['topic_id'])) {
                    $topic = \App\Models\Topic::firstOrCreate(
                        ['topic_name' => 'General'],
                        ['subject' => null, 'description' => null, 'is_active' => true]
                    );
                    $questionData['topic_id'] = $topic->id;
                }

                unset($questionData['topic'], $questionData['topic_name']);

                // Map knowledge_domain -> domain
                if (isset($questionData['knowledge_domain'])) {
                    $questionData['domain'] = $questionData['knowledge_domain'];
                    unset($questionData['knowledge_domain']);
                }

                // Create the question directly with exam_id and order_number
                $question = Question::create($questionData);

                // Sync the exam_questions pivot so the question actually appears in the
                // exam. Exam::questions() is a belongsToMany through exam_questions —
                // setting only questions.exam_id leaves the pivot empty and the question
                // invisible on /admin/exams/{id}/questions.
                if (! empty($questionData['exam_id'])) {
                    DB::table('exam_questions')->updateOrInsert(
                        ['exam_id' => $questionData['exam_id'], 'question_id' => $question->id],
                        [
                            'order_number' => $questionData['order_number'] ?? null,
                            'points' => $questionData['points'] ?? 1,
                        ]
                    );
                }

                // Update active milestones for the encoder (wrapped in try-catch to avoid 500 if table missing)
                try {
                    Milestone::where('encoder_id', $question->created_by)
                        ->where('target_type', 'questions')
                        ->where('status', 'active')
                        ->whereDate('period_start', '<=', now())
                        ->whereDate('period_end', '>=', now())
                        ->increment('current_count');
                } catch (\Exception $e) {
                    \Illuminate\Support\Facades\Log::warning('Milestone increment failed: '.$e->getMessage());
                }

                // Handle matching pairs
                if ($request->question_type === 'matching' && $request->has('matching_pairs')) {
                    foreach ($request->matching_pairs as $pair) {
                        MatchingPair::create([
                            'question_id' => $question->id,
                            'left_item' => $pair['left_item'],
                            'right_item' => $pair['right_item'],
                        ]);
                    }
                }

                // Handle image-specific logic (e.g. associating images if provided directly)
                if ($request->question_type === 'image' && $request->hasFile('images')) {
                    // Logic already handled in #4 (lines 349+)
                }

                // Handle standard options (MCQ, True/False)
                if ($request->has('options')) {
                    foreach ($request->options as $option) {
                        QuestionOption::create([
                            'question_id' => $question->id,
                            'option_text' => $option['option_text'],
                            'is_correct' => $option['is_correct'],
                        ]);
                    }
                }

                // Handle multiple images
                if ($request->hasFile('images')) {
                    $images = $request->file('images');
                    foreach ($images as $index => $image) {
                        if ($image instanceof \Illuminate\Http\UploadedFile) {
                            $path = $this->imageService->uploadQuestionImage($image, $question->id);
                            QuestionImage::create([
                                'question_id' => $question->id,
                                'image_url' => $path,
                                // Assuming we want the order to be consistent with input, 
                                // using the index is fine if frontend provides them in order.
                                'sort_order' => $index, 
                            ]);
                        }
                    }
                } elseif ($request->question_type === 'image' && $request->has('image_url')) {
                    // Handle case where image_url might be provided directly for 'image' type
                    QuestionImage::create([
                        'question_id' => $question->id,
                        'image_url' => $request->image_url,
                        'sort_order' => 0,
                    ]);
                }

                // Load relationships for response
                $question->load(['topic', 'options', 'createdBy', 'images', 'exam', 'passage']);

                return new QuestionResource($question);
            });
        } catch (\Exception $e) {
            \Log::error('QuestionController::store error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to create question',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     */
    public function show($id): QuestionResource
    {
        $question = Question::with(['topic', 'options', 'createdBy', 'images', 'questionStats'])->findOrFail($id);

        return new QuestionResource($question);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): QuestionResource|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_text' => 'sometimes|required|string',
            'question_image' => 'nullable|string',
            'question_type' => 'sometimes|required|in:multiple_choice,true_false,matching,essay,blank,image',
            'topic_id' => 'sometimes|nullable|exists:topics,id',
            'exam_id' => 'nullable|exists:exams,id',
            'domain' => 'nullable|in:cognitive,affective,psychomotor',
            'knowledge_domain' => 'nullable|string|in:cognitive,affective,psychomotor',
            'difficulty' => 'nullable|string|in:easy,medium,hard',
            'explanation' => 'nullable|string',
            'answer' => 'nullable|string',
            'course_id' => 'nullable|integer|exists:courses,id',
            'chapter_id' => 'nullable|integer|exists:chapters,id',
            'sub_topic_id' => 'nullable|integer|exists:sub_topics,id',
            'bloom_level' => 'nullable|in:remember,understand,apply,analyze,evaluate,create',
            'passage_id' => 'nullable|integer',
            'approved' => 'nullable|boolean',
            'points' => 'nullable|integer|min:1',
            'matching_pairs' => 'nullable|array',
            'matching_pairs.*.left_item' => 'required_with:matching_pairs|string',
            'matching_pairs.*.right_item' => 'required_with:matching_pairs|string',
            'options' => 'nullable|array',
            'options.*.option_text' => 'required_with:options|string',
            'options.*.is_correct' => 'required_with:options|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $question = Question::findOrFail($id);

        try {
            return DB::transaction(function () use ($request, $question) {
                $questionData = $request->except(['matching_pairs', 'options']);

                // Handle base64 question_image
                if (isset($questionData['question_image']) && strpos($questionData['question_image'], 'data:image') === 0) {
                    try {
                        // Extract base64 encoded image
                        $image_parts = explode(';base64,', $questionData['question_image']);
                        $image_type_aux = explode('image/', $image_parts[0]);
                        $image_type = $image_type_aux[1];
                        $image_base64 = base64_decode($image_parts[1]);

                        // Generate a unique file name
                        $fileName = 'questions/'.uniqid().'.'.$image_type;

                        // Save the image
                        \Illuminate\Support\Facades\Storage::disk('public')->put($fileName, $image_base64);

                        // Store the path in database
                        $questionData['question_image'] = $fileName;

                        // Optionally delete old image if it exists and is not an external URL
                        if ($question->question_image && ! filter_var($question->question_image, FILTER_VALIDATE_URL)) {
                            \Illuminate\Support\Facades\Storage::disk('public')->delete($question->question_image);
                        }
                    } catch (\Exception $e) {
                        \Illuminate\Support\Facades\Log::error('Failed to decode base64 image on update: '.$e->getMessage());
                        unset($questionData['question_image']);
                    }
                }

                // Map knowledge_domain -> domain
                if (isset($questionData['knowledge_domain'])) {
                    $questionData['domain'] = $questionData['knowledge_domain'];
                    unset($questionData['knowledge_domain']);
                }

                $question->update($questionData);

                // Handle exam_id to sync exam_question pivot record
                if ($request->has('exam_id')) {
                    if (is_null($request->exam_id)) {
                        DB::table('exam_questions')
                            ->where('question_id', $question->id)
                            ->delete();
                    } else {
                        DB::table('exam_questions')->updateOrInsert(
                            ['question_id' => $question->id],
                            [
                                'exam_id' => $request->exam_id,
                                'order_number' => $request->order_number ?? 0,
                                'points' => $request->points ?? 1,
                            ]
                        );
                    }
                }

                // Sync matching pairs
                if ($request->has('matching_pairs')) {
                    $question->matchingPairs()->delete();
                    foreach ($request->matching_pairs as $pair) {
                        MatchingPair::create([
                            'question_id' => $question->id,
                            'left_item' => $pair['left_item'],
                            'right_item' => $pair['right_item'],
                        ]);
                    }
                }

                // Handle image-specific logic (e.g. associating images)
                if ($request->question_type === 'image' && $request->hasFile('images')) {
                    // Logic already handled below
                }

                // Sync options
                if ($request->has('options')) {
                    $question->options()->delete();
                    foreach ($request->options as $option) {
                        QuestionOption::create([
                            'question_id' => $question->id,
                            'option_text' => $option['option_text'],
                            'is_correct' => $option['is_correct'],
                        ]);
                    }
                }

                $question->load(['topic', 'options', 'createdBy', 'images', 'exam', 'matchingPairs', 'passage']);

                return new QuestionResource($question);
            });
        } catch (\Exception $e) {
            \Log::error('QuestionController::update error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to update question',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy($id): JsonResponse
    {
        $question = Question::findOrFail($id);
        $question->delete();

        return response()->json(['message' => 'Question deleted successfully']);
    }

    /**
     * Get questions by topic.
     *
     * @param  int  $topicId
     */
    public function getByTopic($topicId, Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make(['topic_id' => $topicId], [
            'topic_id' => 'nullable|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $questions = Question::where('topic_id', $topicId)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    /**
     * Get questions by type.
     *
     * @param  string  $type
     */
    public function getByType($type, Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make(['question_type' => $type], [
            'question_type' => 'required|in:multiple_choice,true_false,matching,essay,blank',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $questions = Question::where('question_type', $type)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    /**
     * Get approved questions.
     */
    public function getApproved(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        // Get questions that are approved and belong to an exam
        $questions = Question::where('approved', true)
            ->whereHas('exams')
            ->with(['topic', 'options', 'createdBy', 'exam'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    public function getPending(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $questions = Question::where('approved', false)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    public function getByCreator($creatorId, Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make(['created_by' => $creatorId], [
            'created_by' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $questions = Question::where('created_by', $creatorId)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    /**
     * Search questions by text.
     */
    public function search(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $questions = Question::where('question_text', 'like', '%'.$request->query.'%')
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    public function getWithOptions(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $questions = Question::with(['topic', 'options', 'createdBy'])
            ->whereHas('options')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    public function getWithoutOptions(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $questions = Question::with(['topic', 'createdBy'])
            ->whereDoesntHave('options')
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    /**
     * Get question statistics.
     */
    public function getStatistics(): JsonResponse
    {
        $totalQuestions = Question::count();
        $approvedQuestions = Question::where('approved', true)->count();
        $pendingQuestions = Question::where('approved', false)->count();

        $questionsByType = Question::select('question_type')
            ->selectRaw('COUNT(*) as count')
            ->groupBy('question_type')
            ->get();

        $questionsByTopic = Question::select('topic_id')
            ->selectRaw('COUNT(*) as count')
            ->with(['topic:id,subject,topic_name'])
            ->groupBy('topic_id')
            ->get();

        $questionsByCreator = Question::select('created_by')
            ->selectRaw('COUNT(*) as count')
            ->with(['creator:id,name'])
            ->groupBy('created_by')
            ->get();

        return response()->json([
            'total_questions' => $totalQuestions,
            'approved_questions' => $approvedQuestions,
            'pending_questions' => $pendingQuestions,
            'approval_rate' => $totalQuestions > 0 ? round(($approvedQuestions / $totalQuestions) * 100, 2) : 0,
            'questions_by_type' => $questionsByType,
            'questions_by_topic' => $questionsByTopic,
            'questions_by_creator' => $questionsByCreator,
        ]);
    }

    /**
     * Approve a question.
     *
     * @param  int  $id
     */
    public function approve($id): QuestionResource
    {
        $question = Question::findOrFail($id);
        $question->update(['approved' => true]);

        return new QuestionResource($question);
    }

    /**
     * Reject a question.
     *
     * @param  int  $id
     */
    public function reject($id): QuestionResource
    {
        $question = Question::findOrFail($id);
        $question->update(['approved' => false]);

        return new QuestionResource($question);
    }

    /**
     * Get random questions.
     */
    public function getRandom(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'count' => 'nullable|integer|min:1|max:50',
            'topic_id' => 'nullable|exists:topics,id',
            'question_type' => 'nullable|in:multiple_choice,true_false,matching,essay,blank',
            'approved_only' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $count = $request->get('count', 10);
        $query = Question::with(['topic', 'options', 'createdBy']);

        if ($request->has('topic_id')) {
            $query->where('topic_id', $request->topic_id);
        }

        if ($request->has('question_type')) {
            $query->where('question_type', $request->question_type);
        }

        if ($request->get('approved_only', false)) {
            $query->where('approved', true);
        }

        $questions = $query->inRandomOrder()->limit($count)->get();

        return QuestionResource::collection($questions);
    }

    /**
     * Get questions for exam preparation.
     */
    public function getForExamPrep(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'topic_id' => 'nullable|exists:topics,id',
            'count' => 'nullable|integer|min:1|max:100',
            'difficulty' => 'nullable|in:easy,medium,hard',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $count = $request->get('count', 20);
        $query = Question::where('topic_id', $request->topic_id)
            ->where('approved', true)
            ->with(['topic', 'options', 'createdBy']);

        if ($request->has('difficulty')) {
            $query->where('topic_id', $request->topic_id); // Filter by topic for difficulty-based query
        }

        $questions = $query->inRandomOrder()->limit($count)->get();

        return QuestionResource::collection($questions);
    }

    /**
     * Bulk approve questions.
     */
    public function bulkApprove(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_ids' => 'required|array|min:1',
            'question_ids.*' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $updatedCount = Question::whereIn('id', $request->question_ids)
            ->update(['approved' => true]);

        return response()->json([
            'message' => 'Questions approved successfully',
            'updated_count' => $updatedCount,
        ]);
    }

    /**
     * Bulk reject questions.
     */
    public function bulkReject(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_ids' => 'required|array|min:1',
            'question_ids.*' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $updatedCount = Question::whereIn('id', $request->question_ids)
            ->update(['approved' => false]);

        return response()->json([
            'message' => 'Questions rejected successfully',
            'updated_count' => $updatedCount,
        ]);
    }

    /**
    /**
     * Bulk update metadata (department, course, chapter, topic, subtopic, difficulty, etc.)
     * for multiple questions at once.
     */
    public function bulkUpdateMetadata(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_ids' => 'required|array|min:1',
            'question_ids.*' => 'required|exists:questions,id',
            'course_id' => 'nullable|integer|exists:courses,id',
            'chapter_id' => 'nullable|integer|exists:chapters,id',
            'topic_id' => 'nullable|integer|exists:topics,id',
            'sub_topic_id' => 'nullable|integer|exists:sub_topics,id',
            'difficulty' => 'nullable|string|in:easy,medium,hard',
            'knowledge_domain' => 'nullable|string|in:cognitive,affective,psychomotor',
            'bloom_level' => 'nullable|string|in:remember,understand,apply,analyze,evaluate,create',
            'points' => 'nullable|integer|min:0',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Build update data — only include fields that were explicitly sent
        $updateData = [];
        $updatable = ['course_id', 'chapter_id', 'topic_id', 'sub_topic_id', 'difficulty', 'bloom_level', 'points'];
        foreach ($updatable as $field) {
            if ($request->has($field)) {
                $updateData[$field] = $request->input($field);
            }
        }

        // Map knowledge_domain → domain
        if ($request->has('knowledge_domain')) {
            $updateData['domain'] = $request->input('knowledge_domain');
        }

        if (empty($updateData)) {
            return response()->json(['message' => 'No fields to update'], 422);
        }

        $updatedCount = Question::whereIn('id', $request->question_ids)
            ->update($updateData);

        return response()->json([
            'message' => "{$updatedCount} question(s) metadata updated successfully",
            'updated_count' => $updatedCount,
        ]);
    }

    /**
     * Get questions grouped by topic with analytics.
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function getQuestionsByTopicAnalytics(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'nullable|integer|min:1|max:100',
            'include_inactive' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $limit = $request->get('limit', 5);
        $includeInactive = $request->get('include_inactive', false);

        // Get topics with question counts and popularity metrics
        $topicsQuery = Topic::withCount(['questions' => function ($query) use ($includeInactive) {
            if (! $includeInactive) {
                $query->where('approved', true);
            }
        }])
        ->with(['questions' => function ($query) use ($includeInactive) {
            if (! $includeInactive) {
                $query->where('approved', true);
            }
            $query->with(['options', 'createdBy'])
                  ->latest();
        }]);

        if (! $includeInactive) {
            $topicsQuery->where('is_active', true);
        }

        // Calculate popularity score based on question frequency, exam usage, and metadata
        $topics = $topicsQuery->get()->map(function ($topic) {
            $questionCount = $topic->questions_count;

            // Base popularity from question count
            $popularityScore = $questionCount * 10;

            // Additional score from exam usage (count unique exams using this topic's questions)
            $examUsageCount = Question::where('topic_id', $topic->id)
                ->whereNotNull('exam_id')
                ->distinct('exam_id')
                ->count('exam_id');

            // Additional score from topic metadata (tags, learning objectives)
            if (is_array($topic->tags)) {
                $popularityScore += count($topic->tags) * 2;
            }
            if (is_array($topic->learning_objectives)) {
                $popularityScore += count($topic->learning_objectives) * 3;
            }

            // Recent activity bonus
            $recentQuestions = $topic->questions->where('created_at', '>', now()->subDays(30))->count();
            $popularityScore += $recentQuestions * 15;

            return [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
                'question_count' => $questionCount,
                'popularity_score' => $popularityScore,
                'category' => null,
                'tags' => $topic->tags,
                'learning_objectives_count' => is_array($topic->learning_objectives) ? count($topic->learning_objectives) : 0,
                'recent_activity' => $recentQuestions,
                'exam_usage_count' => $examUsageCount,
                'created_at' => $topic->created_at,
                'updated_at' => $topic->updated_at,
            ];
        });

        // Sort by popularity score and limit
        $sortedTopics = $topics->sortByDesc('popularity_score')->take($limit)->values();

        return response()->json([
            'success' => true,
            'data' => [
                'popular_topics' => $sortedTopics,
                'total_topics_analyzed' => $topics->count(),
                'parameters' => [
                    'limit' => $limit,
                    'include_inactive' => $includeInactive,
                ],
            ],
        ]);
    }

    /**
     * Get questions for a specific topic.
     *
     * @param  int  $topicId
     * @return \Illuminate\Http\JsonResponse
     */
    public function getTopicQuestions($topicId, Request $request)
    {
        $validator = Validator::make($request->all(), [
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
            'include_unapproved' => 'nullable|boolean',
            'sort_by' => 'nullable|in:created_at,updated_at,points,question_text',
            'sort_order' => 'nullable|in:asc,desc',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $page = $request->get('page', 1);
        $perPage = $request->get('per_page', 20);
        $includeUnapproved = $request->get('include_unapproved', false);
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');

        $topic = Topic::find($topicId);
        if (! $topic) {
            return response()->json(['error' => 'Topic not found'], 404);
        }

        $questionsQuery = $topic->questions()->with(['options', 'createdBy', 'topic']);

        if (! $includeUnapproved) {
            $questionsQuery->where('approved', true);
        }

        // Apply sorting
        switch ($sortBy) {
            case 'points':
                $questionsQuery->orderBy('points', $sortOrder);
                break;
            case 'question_text':
                $questionsQuery->orderBy('question_text', $sortOrder);
                break;
            case 'updated_at':
                $questionsQuery->orderBy('updated_at', $sortOrder);
                break;
            default:
                $questionsQuery->orderBy('created_at', $sortOrder);
                break;
        }

        $questions = $questionsQuery->paginate($perPage, ['*'], 'page', $page);

        return response()->json([
            'success' => true,
            'data' => [
                'topic' => [
                    'id' => $topic->id,
                    'topic_name' => $topic->topic_name,
                    'category' => null,
                    'is_active' => $topic->is_active,
                    'tags' => $topic->tags,
                    'learning_objectives' => $topic->learning_objectives,
                ],
                'questions' => QuestionResource::collection($questions),
                'pagination' => [
                    'current_page' => $questions->currentPage(),
                    'last_page' => $questions->lastPage(),
                    'per_page' => $questions->perPage(),
                    'total' => $questions->total(),
                    'from' => $questions->firstItem(),
                    'to' => $questions->lastItem(),
                ],
            ],
        ]);
    }

    /**
     * Get questions by chapter.
     *
     * GET /api/chapters/{id}/questions
     *
     * Logic: chapter → topics → sub_topics → questions
     *
     * @param  int  $chapterId
     * @param  Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
     */
    public function getByChapter($chapterId, Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make(['chapter_id' => $chapterId], [
            'chapter_id' => 'required|exists:chapters,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $chapter = \App\Models\Chapter::findOrFail($chapterId);

        // Get questions via: chapter → topics → sub_topics → questions
        $topicIds = $chapter->topics()->pluck('id');
        $subTopicIds = \App\Models\SubTopic::whereIn('topic_id', $topicIds)->pluck('id');

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $query = Question::whereIn('sub_topic_id', $subTopicIds)
            ->with(['subTopic.topic', 'options', 'createdBy']);

        // Apply additional filters
        if ($request->has('approved')) {
            $query->where('approved', $request->boolean('approved'));
        }

        if ($request->has('question_type')) {
            $query->where('question_type', $request->input('question_type'));
        }

        $questions = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    /**
     * Get questions by sub_topic.
     *
     * GET /api/subtopics/{id}/questions
     *
     * Logic: Direct where sub_topic_id = ?
     *
     * @param  int  $subTopicId
     * @param  Request  $request
     * @return \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
     */
    public function getBySubTopic($subTopicId, Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|JsonResponse
    {
        $validator = Validator::make(['sub_topic_id' => $subTopicId], [
            'sub_topic_id' => 'required|exists:sub_topics,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = min(max((int) $request->input('per_page', 10), 1), 100);
        $query = Question::where('sub_topic_id', $subTopicId)
            ->with(['subTopic.topic', 'options', 'createdBy']);

        // Apply additional filters
        if ($request->has('approved')) {
            $query->where('approved', $request->boolean('approved'));
        }

        if ($request->has('question_type')) {
            $query->where('question_type', $request->input('question_type'));
        }

        $questions = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return QuestionResource::collection($questions);
    }

    /**
     * Create exam from a topic.
     *
     * @param  int  $topicId
     * @return \Illuminate\Http\JsonResponse
     */
    public function createExamFromTopic($topicId, Request $request)
    {
        $validator = Validator::make($request->all(), [
            'exam_title' => 'required|string|max:255',
            'category_id' => 'required|exists:exam_categories,id',
            'total_time' => 'required|integer|min:1',
            'use_all_questions' => 'nullable|boolean',
            'question_count' => 'nullable|integer|min:1',
            'randomize_questions' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topic = Topic::find($topicId);
        if (! $topic) {
            return response()->json(['error' => 'Topic not found'], 404);
        }

        // Get questions for the topic
        $questionsQuery = $topic->questions()->where('approved', true);
        $allQuestions = $questionsQuery->get();

        if ($allQuestions->isEmpty()) {
            return response()->json(['error' => 'No approved questions found for this topic'], 400);
        }

        // Determine which questions to use
        $useAllQuestions = $request->get('use_all_questions', true);
        $questionCount = $request->get('question_count');

        if ($useAllQuestions) {
            $selectedQuestions = $allQuestions;
        } elseif ($questionCount && $questionCount <= $allQuestions->count()) {
            $selectedQuestions = $request->get('randomize_questions', false)
                ? $allQuestions->random($questionCount)
                : $allQuestions->take($questionCount);
        } else {
            $selectedQuestions = $allQuestions;
        }

        // Create the exam
        $exam = \App\Models\Exam::create([
            'exam_title' => $request->exam_title,
            'category_id' => $request->category_id,
            'created_by' => $request->user()->id,
            'is_active' => $request->get('is_active', true),
        ]);

        // Associate questions with the exam via pivot table
        foreach ($selectedQuestions as $index => $question) {
            $exam->questions()->attach($question->id, [
                'order_number' => $index + 1,
                'points' => $question->points ?? 1,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Exam created successfully from topic',
            'data' => [
                'exam' => [
                    'id' => $exam->id,
                    'exam_title' => $exam->exam_title,
                    'category_id' => $exam->category_id,
                    'is_active' => $exam->is_active,
                    'created_at' => $exam->created_at,
                ],
                'topic' => [
                    'id' => $topic->id,
                    'topic_name' => $topic->topic_name,
                ],
                'questions_used' => $selectedQuestions->count(),
                'total_questions_available' => $allQuestions->count(),
                'exam_questions' => $selectedQuestions->map(function ($question) {
                    return [
                        'id' => $question->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'points' => $question->points,
                    ];
                }),
            ],
        ]);
    }

    /**
     * Get a question by ID with related questions.
     *
     * @param  int  $id
     */
    public function getWithRelated($id): JsonResponse
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $question = Question::with(['topic', 'options', 'createdBy', 'exam.category'])->findOrFail($id);

        // Check if question belongs to a "Quiz" category (Premium Only)
        $isQuiz = $question->exam && $question->exam->category && 
                  in_array($question->exam->category->slug, ['quiz', 'daily-quiz']);

        if ($isQuiz) {
            $user = auth('sanctum')->user();
            $isPremium = $user && $user->subscriptions()->where('status', 'active')->exists();

            if (! $isPremium) {
                return response()->json([
                    'success' => false,
                    'message' => 'Premium access required for quiz related questions.',
                    'require_premium' => true,
                ], 403);
            }
        }

        // Get related questions
        $relatedIds = $question->related_questions ?? [];
        $relatedQuestions = [];

        if (! empty($relatedIds)) {
            $relatedQuestions = Question::whereIn('id', $relatedIds)
                ->with(['topic', 'options'])
                ->get();
        }

        return response()->json([
            'id' => $question->id,
            'question_text' => $question->question_text,
            'instruction' => $question->instruction,
            'question_image' => $question->question_image,
            'question_type' => $question->question_type,
            'points' => $question->points,
            'topic' => $question->topic ? [
                'id' => $question->topic->id,
                'name' => $question->topic->topic_name,
            ] : null,
            'options' => $question->options,
            'related_questions' => $relatedQuestions,
            'created_at' => $question->created_at,
            'updated_at' => $question->updated_at,
        ]);
    }

    /**
     * Store multiple questions for matching questions (frontend format).
     * This endpoint supports the frontend's original approach of creating
     * multiple individual questions from Column A items.
     */
    public function storeMultiple(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'questions' => 'required|array|min:1',
            'questions.*.question_text' => 'required|string',
            'questions.*.instruction' => 'nullable|string',
            'questions.*.question_image' => 'nullable|string',
            'questions.*.question_type' => 'required|in:multiple_choice,true_false,matching,essay,blank,image',
            'questions.*.topic_id' => 'nullable|exists:topics,id',
            'questions.*.exam_id' => 'nullable|exists:exams,id',
            'questions.*.domain' => 'nullable|in:cognitive,affective,psychomotor',
            'questions.*.bloom_level' => 'nullable|in:remember,understand,apply,analyze,evaluate,create',
            'questions.*.passage_id' => 'nullable|integer',
            'questions.*.points' => 'nullable|integer|min:1',
            'questions.*.explanation' => 'nullable|string',
            'questions.*.approved' => 'nullable|boolean',
            'questions.*.options' => 'required|array',
            'questions.*.options.*.option_text' => 'required_with:questions.*.options|string',
            'questions.*.options.*.is_correct' => 'required_with:questions.*.options|boolean',
        ]);

        if ($validator->fails()) {
            Log::error('VAL_FAIL QuestionController::storeMultiple: '.json_encode($validator->errors()));

            return response()->json(['errors' => $validator->errors()], 422);
        }

        return DB::transaction(function () use ($request) {
            $createdQuestions = [];
            $questionData = $request->all();

            // Auto-set created_by from authenticated user if not provided
            if (empty($questionData['created_by']) && $request->user()) {
                $questionData['created_by'] = $request->user()->id;
            }

            foreach ($questionData['questions'] as $index => $questionInput) {
                // Create question
                $question = Question::create([
                    'question_text' => $questionInput['question_text'],
                    'instruction' => $questionInput['instruction'] ?? null,
                    'question_image' => $questionInput['question_image'] ?? null,
                    'question_type' => $questionInput['question_type'],
                    'topic_id' => $questionInput['topic_id'],
                    'exam_id' => $questionInput['exam_id'] ?? null,
                    'passage_id' => $questionInput['passage_id'] ?? null,
                    'points' => $questionInput['points'] ?? 1,
                    'explanation' => $questionInput['explanation'] ?? null,
                    'approved' => $questionInput['approved'] ?? true,
                    'order_number' => $questionInput['exam_id'] ? $index + 1 : 0,
                    'created_by' => $questionData['created_by'] ?? $questionInput['created_by'] ?? null,
                ]);

                // Sync the exam_questions pivot (same fix as store()) so bulk-created
                // questions actually appear in the exam they were created for.
                if (! empty($questionInput['exam_id'])) {
                    DB::table('exam_questions')->updateOrInsert(
                        ['exam_id' => $questionInput['exam_id'], 'question_id' => $question->id],
                        [
                            'order_number' => $question->order_number ?: null,
                            'points' => $question->points ?? 1,
                        ]
                    );
                }

                // Update active milestones for encoder
                if ($question->created_by) {
                    Milestone::where('encoder_id', $question->created_by)
                        ->where('target_type', 'questions')
                        ->where('status', 'active')
                        ->whereDate('period_start', '<=', now())
                        ->whereDate('period_end', '>=', now())
                        ->increment('current_count');
                }

                // Create options for the question
                if (isset($questionInput['options']) && is_array($questionInput['options'])) {
                    foreach ($questionInput['options'] as $option) {
                        QuestionOption::create([
                            'question_id' => $question->id,
                            'option_text' => $option['option_text'],
                            'is_correct' => $option['is_correct'],
                        ]);
                    }
                }

                $createdQuestions[] = $question->load(['topic', 'options', 'createdBy']);
            }

            return response()->json([
                'success' => true,
                'message' => 'Questions created successfully',
                'data' => [
                    'questions' => $createdQuestions,
                    'total_created' => count($createdQuestions),
                ],
            ]);
        });
    }

    /**
     * Auto-fill explanation for a question.
     * If explanation exists, returns it. If not, generates via AI, saves, then returns.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function submitAnswer(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'selectedAnswer' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        try {
            $question = Question::with('options')->findOrFail($id);
            $selectedAnswer = $request->selectedAnswer;

            $result = $this->aiAutoFillService->getOrGenerateExplanation($question, $selectedAnswer);

            return response()->json($result);
        } catch (\Exception $e) {
            Log::error('QuestionController::submitAnswer error: ' . $e->getMessage());

            return response()->json([
                'questionId' => (int) $id,
                'correctAnswer' => null,
                'explanation' => 'Explanation is currently unavailable. Please try again later.',
                'source' => 'error',
            ], 500);
        }
    }

    /**
     * Improve a question's options and explanation using AI.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\JsonResponse
     */
    public function improve(Request $request, $id): JsonResponse
    {
        try {
            $result = $this->questionImprovementService
                ->setUserContext($request->user()?->id)
                ->improveQuestion((int) $id);

            if (!$result['success']) {
                return response()->json($result, 422);
            }

            return response()->json($result);
        } catch (\Exception $e) {
            Log::error('QuestionController::improve error: ' . $e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to improve question.',
            ], 500);
        }
    }

    public function getShuffleRule(int $questionId): JsonResponse
    {
        $question = Question::find($questionId);
        if (!$question) {
            return response()->json(['success' => false, 'message' => 'Question not found'], 404);
        }

        $rule = \App\Models\QuestionShuffleRule::where('question_id', $questionId)->first();

        return response()->json([
            'success' => true,
            'data' => $rule,
        ]);
    }
}
