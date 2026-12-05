<?php

namespace App\Http\Controllers\Api\V1\Question;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\QuestionResource;
use App\Models\Exam;
use App\Models\ExamAttempt;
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

class QuestionController extends BaseController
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
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            // Honor per_page (capped, like the exams endpoint) so admin crawls
            // fetch the full corpus instead of a hardcoded 10-per-page cap.
            $perPage = min(max((int) $request->query('per_page', 10), 1), 100);

            // `exam` is required by the CMS departments/exams pages: questions
            // link to exams only through the exam_questions pivot (there is no
            // exam_id column), so without this eager load the pages cannot
            // attribute questions to exams/departments at all.
            $query = Question::with(['topic', 'options', 'createdBy', 'instructions', 'passage.instructions', 'group.instructions', 'exam']);

            // The exam Questions tab passes exam_id. Questions belong to an
            // exam through the pivot only, so an unfiltered list would mix in
            // every unrelated question the staff member can see.
            if ($request->filled('exam_id')) {
                $examId = (int) $request->query('exam_id');
                $query->whereHas('exams', fn ($examQuery) => $examQuery->where('exams.id', $examId));
            }

            $questions = $query->orderBy('created_at', 'desc')->paginate($perPage);

            return $this->paginatedResponse($questions, 'Questions retrieved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to load questions', $e);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_text' => 'required|string',
            'question_image' => 'nullable|string',
            'question_type' => 'required|in:multiple_choice,true_false,matching,essay,blank',
            'topic_id' => 'nullable|exists:topics,id',
            'exam_id' => 'nullable|exists:exams,id',
            'domain' => 'nullable|in:cognitive,affective,psychomotor',
            'bloom_level' => 'nullable|in:remember,understand,apply,analyze,evaluate,create',
            'passage_id' => [
                'nullable',
                'integer',
                function ($attribute, $value, $fail) {
                    if ($value && \Illuminate\Support\Facades\Schema::hasTable('passages')) {
                        if (!\App\Models\Passage::find($value)) {
                            $fail('The selected passage does not exist.');
                        }
                    }
                },
            ],
            'topic' => 'nullable|string',
            'answer' => 'nullable|string',
            'explanation' => 'nullable|string',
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
            'difficulty' => 'nullable|in:easy,medium,hard',
            'explanation' => 'nullable|string',
            'answer' => 'nullable|string',
            'course_id' => 'nullable|integer|exists:courses,id',
            'chapter_id' => 'nullable|integer|exists:chapters,id',
            'sub_topic_id' => 'nullable|integer|exists:sub_topics,id',
            'knowledge_domain' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $result = DB::transaction(function () use ($request) {
                $questionData = $request->except(['images', 'topic', 'matching_pairs', 'options']);

                if (isset($questionData['question_image']) && strpos($questionData['question_image'], 'data:image') === 0) {
                    try {
                        $image_parts = explode(';base64,', $questionData['question_image']);
                        $image_type_aux = explode('image/', $image_parts[0]);
                        $image_type = $image_type_aux[1];
                        $image_base64 = base64_decode($image_parts[1]);
                        $fileName = 'questions/'.uniqid().'.'.$image_type;
                        Storage::disk('public')->put($fileName, $image_base64);
                        $questionData['question_image'] = $fileName;
                    } catch (\Exception $e) {
                        Log::error('Failed to decode base64 image on store: '.$e->getMessage());
                        unset($questionData['question_image']);
                    }
                }

                if (empty($questionData['created_by']) && $request->user()) {
                    $questionData['created_by'] = $request->user()->id;
                }

                if (! isset($questionData['order_number']) && isset($questionData['exam_id'])) {
                    $questionData['order_number'] = DB::table('exam_questions')
                        ->where('exam_id', $questionData['exam_id'])
                        ->max('order_number') + 1;
                }

                // Resolve a topic so every question is always linked to a valid topic_id.
                // The QuestionObserver requires a topic_id; the frontend may send either a
                // numeric topic_id, a topic name string (topic / topic_name), or nothing at all.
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

                $question = Question::create($questionData);

                try {
                    Milestone::where('encoder_id', $question->created_by)
                        ->where('target_type', 'questions')
                        ->where('status', 'active')
                        ->whereDate('period_start', '<=', now())
                        ->whereDate('period_end', '>=', now())
                        ->increment('current_count');
                } catch (\Exception $e) {
                    Log::warning('Milestone increment failed: '.$e->getMessage());
                }

                if ($request->question_type === 'matching' && $request->has('matching_pairs')) {
                    foreach ($request->matching_pairs as $pair) {
                        MatchingPair::create([
                            'question_id' => $question->id,
                            'left_item' => $pair['left_item'],
                            'right_item' => $pair['right_item'],
                        ]);
                    }
                }

                if ($request->has('options')) {
                    foreach ($request->options as $option) {
                        QuestionOption::create([
                            'question_id' => $question->id,
                            'option_text' => $option['option_text'],
                            'is_correct' => $option['is_correct'],
                        ]);
                    }
                }

                if ($request->hasFile('images')) {
                    $images = $request->file('images');
                    foreach ($images as $index => $image) {
                        if ($image instanceof \Illuminate\Http\UploadedFile) {
                            $path = $this->imageService->uploadQuestionImage($image, $question->id);
                            QuestionImage::create([
                                'question_id' => $question->id,
                                'image_url' => $path,
                                'sort_order' => $index,
                            ]);
                        }
                    }
                }

                $question->load(['topic', 'options', 'createdBy', 'images', 'exam', 'passage.instructions', 'group.instructions', 'instructions']);

                return new QuestionResource($question);
            });

            return $this->createdResponse($result, 'Question created successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to create question', $e);
        }
    }

    /**
     * Bulk upload images for image-based questions
     */
    public function bulkImageUpload(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'images' => 'required|array|min:1',
            'images.*' => 'required|image|max:10240|mimes:jpg,jpeg,png,webp',
            'exam_id' => 'required|integer|exists:exams,id',
            'question_type' => 'required|in:multiple_choice,true_false,essay,blank',
            'question_text' => 'required|string',
            'points' => 'nullable|integer|min:1',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $result = DB::transaction(function () use ($request) {
                $examId = $request->input('exam_id');
                $questionType = $request->input('question_type', 'multiple_choice');
                $questionText = $request->input('question_text', '[Image-based question]');
                $points = $request->input('points', 1);
                $images = $request->file('images');
                $userId = $request->user()?->id;

                // Get current max order number for this exam
                $currentMaxOrder = DB::table('exam_questions')
                    ->where('exam_id', $examId)
                    ->max('order_number') ?? 0;

                // Get or create default topic
                $topic = \App\Models\Topic::firstOrCreate(
                    ['topic_name' => 'General'],
                    ['subject' => null, 'description' => null, 'is_active' => true]
                );

                $createdQuestions = [];
                $failedImages = [];

                foreach ($images as $index => $image) {
                    if (!($image instanceof \Illuminate\Http\UploadedFile)) {
                        $failedImages[] = [
                            'index' => $index,
                            'filename' => 'unknown',
                            'error' => 'Invalid file'
                        ];
                        continue;
                    }

                    try {
                        // Create question record
                        $question = Question::create([
                            'question_text' => $questionText,
                            'question_type' => $questionType,
                            'exam_id' => $examId,
                            'topic_id' => $topic->id,
                            'created_by' => $userId,
                            'points' => $points,
                            'approved' => true,
                            'order_number' => $currentMaxOrder + $index + 1,
                        ]);

                        // Upload image using ImageService
                        $imagePath = $this->imageService->uploadQuestionImage($image, $question->id);

                        // Update question with image path
                        $question->update(['question_image' => $imagePath]);

                        // Attach question to exam
                        DB::table('exam_questions')->insert([
                            'exam_id' => $examId,
                            'question_id' => $question->id,
                            'order_number' => $currentMaxOrder + $index + 1,
                            'points' => $points,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);

                        // Update milestone
                        try {
                            Milestone::where('encoder_id', $userId)
                                ->where('target_type', 'questions')
                                ->where('status', 'active')
                                ->whereDate('period_start', '<=', now())
                                ->whereDate('period_end', '>=', now())
                                ->increment('current_count');
                        } catch (\Exception $e) {
                            Log::warning('Milestone increment failed: '.$e->getMessage());
                        }

                        $createdQuestions[] = [
                            'id' => $question->id,
                            'order_number' => $currentMaxOrder + $index + 1,
                            'image_path' => $imagePath,
                        ];

                    } catch (\Exception $e) {
                        Log::error("Failed to create question for image {$index}: " . $e->getMessage());
                        $failedImages[] = [
                            'index' => $index,
                            'filename' => $image->getClientOriginalName(),
                            'error' => $e->getMessage()
                        ];
                    }
                }

                return [
                    'created_count' => count($createdQuestions),
                    'failed_count' => count($failedImages),
                    'created_questions' => $createdQuestions,
                    'failed_images' => $failedImages,
                ];
            });

            if ($result['failed_count'] > 0) {
                return $this->successResponse($result, "Created {$result['created_count']} questions, {$result['failed_count']} failed");
            }

            return $this->createdResponse($result, "Successfully created {$result['created_count']} questions");

        } catch (\Exception $e) {
            Log::error('Bulk image upload failed: ' . $e->getMessage());
            return $this->serverErrorResponse('Failed to bulk upload images', $e);
        }
    }

    /**
     * Display the specified resource.
     */
    public function show($id): JsonResponse
    {
        try {
            $question = Question::with(['topic', 'options', 'createdBy', 'images', 'questionStats', 'instructions', 'passage.instructions', 'group.instructions'])->findOrFail($id);
            return $this->successResponse(new QuestionResource($question), 'Question retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Question not found');
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_text' => 'sometimes|required|string',
            'question_image' => 'nullable|string',
            'question_type' => 'sometimes|required|in:multiple_choice,true_false,matching,essay,blank',
            'topic_id' => 'sometimes|nullable|exists:topics,id',
            'exam_id' => 'nullable|exists:exams,id',
            'domain' => 'nullable|in:cognitive,affective,psychomotor',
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
            'difficulty' => 'nullable|in:easy,medium,hard',
            'explanation' => 'nullable|string',
            'answer' => 'nullable|string',
            'course_id' => 'nullable|integer|exists:courses,id',
            'chapter_id' => 'nullable|integer|exists:chapters,id',
            'sub_topic_id' => 'nullable|integer|exists:sub_topics,id',
            'knowledge_domain' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $question = Question::findOrFail($id);

            $result = DB::transaction(function () use ($request, $question) {
                $questionData = $request->except(['matching_pairs', 'options']);
                 // Map frontend field names to database columns
                if (isset($questionData['knowledge_domain'])) {
                    $questionData['domain'] = $questionData['knowledge_domain'];
                    unset($questionData['knowledge_domain']);
                }

                if (isset($questionData['question_image']) && strpos($questionData['question_image'], 'data:image') === 0) {
                    try {
                        $image_parts = explode(';base64,', $questionData['question_image']);
                        $image_type_aux = explode('image/', $image_parts[0]);
                        $image_type = $image_type_aux[1];
                        $image_base64 = base64_decode($image_parts[1]);
                        $fileName = 'questions/'.uniqid().'.'.$image_type;
                        Storage::disk('public')->put($fileName, $image_base64);
                        $questionData['question_image'] = $fileName;

                        if ($question->question_image && ! filter_var($question->question_image, FILTER_VALIDATE_URL)) {
                            Storage::disk('public')->delete($question->question_image);
                        }
                    } catch (\Exception $e) {
                        Log::error('Failed to decode base64 image on update: '.$e->getMessage());
                        unset($questionData['question_image']);
                    }
                }

                $question->update($questionData);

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

                $question->load(['topic', 'options', 'createdBy', 'images', 'exam', 'matchingPairs', 'passage.instructions', 'group.instructions', 'instructions']);

                return new QuestionResource($question);
            });

            return $this->successResponse($result, 'Question updated successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to update question', $e);
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): JsonResponse
    {
        try {
            $question = Question::findOrFail($id);
            $question->delete();
            return $this->noContentResponse('Question deleted successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Question not found');
        }
    }

    /**
     * Get questions by topic.
     */
    public function getByTopic($topicId): JsonResponse
    {
        $validator = Validator::make(['topic_id' => $topicId], [
            'topic_id' => 'nullable|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $questions = Question::where('topic_id', $topicId)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($questions, 'Questions retrieved successfully');
    }

    /**
     * Get questions by type.
     */
    public function getByType($type): JsonResponse
    {
        $validator = Validator::make(['question_type' => $type], [
            'question_type' => 'required|in:multiple_choice,true_false,matching,essay,blank',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $questions = Question::where('question_type', $type)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($questions, 'Questions retrieved successfully');
    }

    /**
     * Get approved questions.
     */
    public function getApproved(): JsonResponse
    {
        $questions = Question::where('approved', true)
            ->whereHas('exams')
            ->with(['topic', 'options', 'createdBy', 'exam'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($questions, 'Approved questions retrieved successfully');
    }

    /**
     * Get pending questions.
     */
    public function getPending(): JsonResponse
    {
        $questions = Question::where('approved', false)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($questions, 'Pending questions retrieved successfully');
    }

    /**
     * Get questions by creator.
     */
    public function getByCreator($creatorId): JsonResponse
    {
        $validator = Validator::make(['created_by' => $creatorId], [
            'created_by' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $questions = Question::where('created_by', $creatorId)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($questions, 'Questions retrieved successfully');
    }

    /**
     * Search questions by text.
     */
    public function search(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $questions = Question::where('question_text', 'like', '%'.$request->query.'%')
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($questions, 'Search results retrieved successfully');
    }

    /**
     * Get questions with options.
     */
    public function getWithOptions(): JsonResponse
    {
        $questions = Question::with(['topic', 'options', 'createdBy'])
            ->whereHas('options')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($questions, 'Questions with options retrieved successfully');
    }

    /**
     * Get questions without options.
     */
    public function getWithoutOptions(): JsonResponse
    {
        $questions = Question::with(['topic', 'createdBy'])
            ->whereDoesntHave('options')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return $this->paginatedResponse($questions, 'Questions without options retrieved successfully');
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

        return $this->successResponse([
            'total_questions' => $totalQuestions,
            'approved_questions' => $approvedQuestions,
            'pending_questions' => $pendingQuestions,
            'approval_rate' => $totalQuestions > 0 ? round(($approvedQuestions / $totalQuestions) * 100, 2) : 0,
            'questions_by_type' => $questionsByType,
            'questions_by_topic' => $questionsByTopic,
            'questions_by_creator' => $questionsByCreator,
        ], 'Statistics retrieved successfully');
    }

    /**
     * Approve a question.
     */
    public function approve($id): JsonResponse
    {
        try {
            $question = Question::findOrFail($id);
            $question->update(['approved' => true]);
            return $this->successResponse(new QuestionResource($question), 'Question approved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Question not found');
        }
    }

    /**
     * Reject a question.
     */
    public function reject($id): JsonResponse
    {
        try {
            $question = Question::findOrFail($id);
            $question->update(['approved' => false]);
            return $this->successResponse(new QuestionResource($question), 'Question rejected successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Question not found');
        }
    }

    /**
     * Get random questions.
     */
    public function getRandom(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'count' => 'nullable|integer|min:1|max:50',
            'topic_id' => 'nullable|exists:topics,id',
            'question_type' => 'nullable|in:multiple_choice,true_false,matching,essay,blank',
            'approved_only' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $count = $request->get('count', 10);
        $query = Question::with(['topic', 'options', 'createdBy', 'instructions', 'passage.instructions', 'group.instructions']);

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

        return $this->successResponse(QuestionResource::collection($questions), 'Random questions retrieved successfully');
    }

    /**
     * Get questions for exam preparation.
     */
    public function getForExamPrep(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'topic_id' => 'nullable|exists:topics,id',
            'count' => 'nullable|integer|min:1|max:100',
            'difficulty' => 'nullable|in:easy,medium,hard',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $count = $request->get('count', 20);
        $query = Question::where('topic_id', $request->topic_id)
            ->where('approved', true)
            ->with(['topic', 'options', 'createdBy', 'instructions', 'passage.instructions', 'group.instructions']);

        if ($request->has('difficulty')) {
            $query->where('topic_id', $request->topic_id);
        }

        $questions = $query->inRandomOrder()->limit($count)->get();

        return $this->successResponse(QuestionResource::collection($questions), 'Exam prep questions retrieved successfully');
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
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $updatedCount = Question::whereIn('id', $request->question_ids)
            ->update(['approved' => true]);

        return $this->successResponse([
            'updated_count' => $updatedCount,
        ], 'Questions approved successfully');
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
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $updatedCount = Question::whereIn('id', $request->question_ids)
            ->update(['approved' => false]);

        return $this->successResponse([
            'updated_count' => $updatedCount,
        ], 'Questions rejected successfully');
    }

    /**
     * Get questions grouped by topic with analytics.
     */
    public function getQuestionsByTopicAnalytics(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'limit' => 'nullable|integer|min:1|max:100',
            'include_inactive' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $limit = $request->get('limit', 5);
        $includeInactive = $request->get('include_inactive', false);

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

        $topics = $topicsQuery->get()->map(function ($topic) {
            $questionCount = $topic->questions_count;
            $popularityScore = $questionCount * 10;

            $examUsageCount = Question::where('topic_id', $topic->id)
                ->whereNotNull('exam_id')
                ->distinct('exam_id')
                ->count('exam_id');

            if (is_array($topic->tags)) {
                $popularityScore += count($topic->tags) * 2;
            }
            if (is_array($topic->learning_objectives)) {
                $popularityScore += count($topic->learning_objectives) * 3;
            }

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

        $sortedTopics = $topics->sortByDesc('popularity_score')->take($limit)->values();

        return $this->successResponse([
            'popular_topics' => $sortedTopics,
            'total_topics_analyzed' => $topics->count(),
            'parameters' => [
                'limit' => $limit,
                'include_inactive' => $includeInactive,
            ],
        ], 'Topic analytics retrieved successfully');
    }

    /**
     * Get questions for a specific topic.
     */
    public function getTopicQuestions($topicId, Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'page' => 'nullable|integer|min:1',
            'per_page' => 'nullable|integer|min:1|max:100',
            'include_unapproved' => 'nullable|boolean',
            'sort_by' => 'nullable|in:created_at,updated_at,points,question_text',
            'sort_order' => 'nullable|in:asc,desc',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $page = $request->get('page', 1);
        $perPage = $request->get('per_page', 20);
        $includeUnapproved = $request->get('include_unapproved', false);
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');

        $topic = Topic::find($topicId);
        if (! $topic) {
            return $this->notFoundResponse('Topic not found');
        }

        $questionsQuery = $topic->questions()->with(['options', 'createdBy', 'topic', 'instructions', 'passage.instructions', 'group.instructions']);

        if (! $includeUnapproved) {
            $questionsQuery->where('approved', true);
        }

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

        return $this->successResponse([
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
        ], 'Topic questions retrieved successfully');
    }

    /**
     * Get a question by ID with related questions.
     */
    public function getWithRelated($id): JsonResponse
    {
        $validator = Validator::make(['id' => $id], [
            'id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $question = Question::with(['topic', 'options', 'createdBy', 'exam.category'])->findOrFail($id);

            $isQuiz = $question->exam && $question->exam->category && 
                      in_array($question->exam->category->slug, ['quiz', 'daily-quiz']);

            if ($isQuiz) {
                $user = auth('sanctum')->user();
                $isPremium = $user && $user->subscriptions()->where('status', 'active')->exists();

                if (! $isPremium) {
                    return $this->forbiddenResponse('Premium access required for quiz related questions.');
                }
            }

            $relatedIds = $question->related_questions ?? [];
            $relatedQuestions = [];

            if (! empty($relatedIds)) {
                $relatedQuestions = Question::whereIn('id', $relatedIds)
                    ->with(['topic', 'options'])
                    ->get();
            }

            return $this->successResponse([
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
            ], 'Question with related retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Question not found');
        }
    }

    /**
     * Store multiple questions.
     */
    public function storeMultiple(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'questions' => 'required|array|min:1',
            'questions.*.question_text' => 'required|string',
            'questions.*.instruction' => 'nullable|string',
            'questions.*.question_image' => 'nullable|string',
            'questions.*.question_type' => 'required|in:multiple_choice,true_false,matching,essay,blank',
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
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $result = DB::transaction(function () use ($request) {
                $createdQuestions = [];
                $questionData = $request->all();

                if (empty($questionData['created_by']) && $request->user()) {
                    $questionData['created_by'] = $request->user()->id;
                }

                foreach ($questionData['questions'] as $index => $questionInput) {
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

                    if ($question->created_by) {
                        Milestone::where('encoder_id', $question->created_by)
                            ->where('target_type', 'questions')
                            ->where('status', 'active')
                            ->whereDate('period_start', '<=', now())
                            ->whereDate('period_end', '>=', now())
                            ->increment('current_count');
                    }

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

                return [
                    'questions' => $createdQuestions,
                    'total_created' => count($createdQuestions),
                ];
            });

            return $this->createdResponse($result, 'Questions created successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to create questions', $e);
        }
    }

    /**
     * Submit an answer for a question.
     */
    public function submitAnswer(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'selectedAnswer' => 'required|string|max:500',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $question = Question::with('options')->findOrFail($id);
            $selectedAnswer = $request->selectedAnswer;
            // C-2 (security audit): this practice endpoint reveals the correct
            // answer and explanation. Deny it while the student has an active
            // test/real-exam attempt on any exam containing this question, so
            // it cannot be used as a live answer-key lookup mid-exam.
            $hasActiveSecureAttempt = ExamAttempt::query()
                ->where('user_id', $request->user()->id)
                ->whereIn('mode', ['test', 'real_exam', 'real_state'])
                ->whereIn('status', ['started', 'in_progress'])
                ->where(function ($q) {
                    $q->whereNull('end_time')->orWhere('end_time', '>', now());
                })
                ->whereHas('exam.questions', function ($q) use ($id) {
                    $q->where('questions.id', $id);
                })
                ->exists();

            if ($hasActiveSecureAttempt) {
                Log::warning('Practice answer-key request blocked during active exam attempt', [
                    'user_id' => $request->user()->id,
                    'question_id' => (int) $id,
                ]);

                return $this->errorResponse(
                    'Answer keys are locked while you have an active exam attempt. Submit your exam first.',
                    403
                );
            }


            $result = $this->aiAutoFillService->getOrGenerateExplanation($question, $selectedAnswer);

            return $this->successResponse($result, 'Answer submitted successfully');
        } catch (\Exception $e) {
            Log::error('QuestionController::submitAnswer error: ' . $e->getMessage());

            return $this->successResponse([
                'questionId' => (int) $id,
                'correctAnswer' => null,
                'explanation' => 'Explanation is currently unavailable. Please try again later.',
                'source' => 'error',
            ], 'Answer submitted with error');
        }
    }

    /**
     * Improve a question using AI.
     */
    public function improve(Request $request, $id): JsonResponse
    {
        try {
            $result = $this->questionImprovementService
                ->setUserContext($request->user()?->id)
                ->improveQuestion((int) $id);

            if (!$result['success']) {
                return $this->errorResponse($result['message'] ?? 'Failed to improve question', 422);
            }

            return $this->successResponse($result, 'Question improved successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to improve question.', $e);
        }
    }
}