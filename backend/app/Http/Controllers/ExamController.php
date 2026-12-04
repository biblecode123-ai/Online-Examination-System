<?php

namespace App\Http\Controllers;

use App\Http\Resources\ExamResource;
use App\Models\Exam;
use App\Models\ExamCategory;
use App\Models\ExamAttempt;
use App\Models\Instruction;
use App\Models\Milestone;
use App\Models\Question;
use App\Models\Topic;
use App\Models\User;
use App\Services\TelegramService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;

class ExamController extends Controller
{
    public function __construct()
    {
    }

    use \App\Http\Controllers\Concerns\HasCursorPagination;
    /**
     * Get all exams for a specific topic.
     */

    public function getallexams(Request $request)
    {
        try {
            $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
            $page = (int) $request->query('page', 1);
            $user = $request->user();
            $cacheKey = "exams_all_p{$page}_pp{$perPage}".($user ? "_u{$user->id}" : '_guest');

            $exams = Cache::remember($cacheKey, 120, function () use ($perPage, $user) {
                $query = Exam::with(['category', 'creator', 'department'])
                    ->orderBy('created_at', 'desc');

                // Audience filter: hide premium/tutorial/specific exams the user cannot access
                \App\Services\EntitlementService::applyAudienceFilter($query, $user);

                return $query->paginate($perPage);
            });

            return ExamResource::collection($exams);
        } catch (\Exception $e) {
            \Log::error('ExamController::getallexams error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve exams',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error'
            ], 500);
        }
    }

    /**
     * Get topic details with questions for exam creation.
     */
    public function getTopicWithQuestions(int $topicId): \Illuminate\Http\JsonResponse
    {
        $topic = Topic::withCount('questions')->findOrFail($topicId);

        if ($topic->questions_count == 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'No questions found for this topic',
            ], 404);
        }

        $questions = Question::where('topic_id', $topicId)
            ->where('approved', true)
            ->with('options')
            ->orderBy('created_at', 'desc')
            ->paginate(10);

        return response()->json([
            'status' => 'success',
            'data' => [
                'topic' => new \App\Http\Resources\TopicResource($topic),
                'questions' => \App\Http\Resources\QuestionResource::collection($questions),
                'total_questions' => $questions->total(),
            ],
        ]);
    }

    /**
     * Create exam from topic.
     */
    /**
     * Create exam from topic (CORE FEATURE).
     * POST /api/exams/from-topic
     */
    public function createFromTopic(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'topic_id' => 'required|integer|exists:topics,id',
            'category_id' => 'required|integer|exists:exam_categories,id',
            'department_id' => 'required|integer|exists:departments,id',
            'course_id' => 'nullable|exists:courses,id',
            'password' => 'nullable|string|min:4',
            'limit' => 'nullable|integer|min:1',
            'shuffle' => 'nullable|boolean',
            'is_premium' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 400);
        }

        $topic = Topic::findOrFail($request->input('topic_id'));

        // Fetch all questions WHERE topic_id = given
        $questions = Question::where('topic_id', $topic->id)
            ->where('approved', true)
            ->get();

        // If no questions → return error
        if ($questions->isEmpty()) {
            return response()->json([
                'status' => 'error',
                'message' => 'No approved questions found for this topic',
            ], 404);
        }

        // Optionally shuffle
        if ($request->input('shuffle', false)) {
            $questions = $questions->shuffle();
        }

        // Optionally limit
        $limit = $request->input('limit');
        if ($limit && $limit < $questions->count()) {
            $questions = $questions->take($limit);
        }

        $category = \App\Models\ExamCategory::findOrFail($request->input('category_id'));

        // Real exam password logic
        if ($category->is_real_exam && empty($request->input('password'))) {
            return response()->json([
                'status' => 'error',
                'message' => 'Real exam categories require a password.',
            ], 400);
        }

        // Create exam: exam_title = topic_name (EXACTLY AS USER REQUESTED)
        $exam = Exam::create([
            'exam_title' => $topic->topic_name,
            'category_id' => $request->input('category_id'),
            'department_id' => $request->input('department_id'),
            'course_id' => $request->input('course_id'),
            'password' => $request->input('password'),
            'total_time' => 60, // Default time
            'is_active' => true,
            'is_premium' => $request->boolean('is_premium', true),
            'audience' => $request->input('audience', $request->boolean('is_premium', true) ? 'premium' : 'public'),
            'created_by' => auth()->id() ?? 1,
        ]);

        // Attach questions to the exam using the pivot table (Many-to-Many)
        $attachData = [];
        foreach ($questions as $index => $question) {
            $attachData[$question->id] = [
                'order_number' => $index + 1,
                'points' => 1,
            ];
        }
        $exam->questions()->attach($attachData);

        return response()->json([
            'exam' => new ExamResource($exam->load('category')),
            'total_questions_added' => $questions->count(),
        ]);
    }

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {
        try {
            $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
            $query = Exam::with(['category', 'creator', 'department'])->withCount('questions');

            // Only return active exams for students, unless an admin or specific 'all' flag is provided.
            // This route is public, so resolve the caller from the Sanctum bearer token explicitly:
            // without it every request looked like a guest, which hid premium and inactive exams
            // from the CMS admins who manage them (and from entitled subscribers).
            $user = $request->user() ?? auth('sanctum')->user();
            $isAdmin = $user && $user->hasAnyRole(['admin', 'encoder', 'teacher']);

            if (! $isAdmin && ! $request->query('include_inactive')) {
                $query->where(function ($q) use ($user) {
                    $q->where('is_active', true);

                    // Teacher-governed REAL exams stay visible to their
                    // ASSIGNED students in Ready/Started state even though
                    // Ready exams are is_active=0 (Ready = visible but
                    // not startable; the start gate lives in RealExamService).
                    if ($user) {
                        $q->orWhere(function ($visible) use ($user) {
                            $visible->whereNotNull('lifecycle_status')
                                ->whereIn('lifecycle_status', ['ready', 'started'])
                                ->whereHas('audienceAssignments', fn ($a) => $a->where('user_id', $user->id));
                        });
                    }
                });
            }

            if ($request->filled('dept_id')) {
                $query->where('department_id', $request->dept_id);
            }

            // Audience filter: hide premium/tutorial/specific exams the user cannot access
            \App\Services\EntitlementService::applyAudienceFilter($query, $user);

            $exams = $this->paginateWithCursor($query, $request, $perPage);

            return ExamResource::collection($exams);
        } catch (\Exception $e) {
            \Log::error('ExamController::index error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve exams',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error'
            ], 500);
        }
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): ExamResource|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'exam_title' => 'required|string|max:255',
            'academic_year' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'password' => 'nullable|string|max:255',
            'total_time' => 'required|integer|min:1',
            'passing_percentage' => 'nullable|integer|min:0|max:100',
            'category_id' => 'required|exists:exam_categories,id',
            'department_id' => 'nullable|exists:departments,id',
            'course_id' => 'nullable|exists:courses,id',
            'created_by' => 'nullable|exists:users,id',
            'is_active' => 'nullable|boolean',
            'is_premium' => 'nullable|boolean',
            // Quiz-specific fields (only meaningful for the 'quiz' category)
            'active_from' => 'nullable|date',
            'active_until' => 'nullable|date|after_or_equal:active_from',
            'league_id' => 'nullable|exists:leagues,id',
            'audience' => 'nullable|in:public,premium,tutorial,specific',
            'audience_user_ids' => 'nullable|array',
            'audience_user_ids.*' => 'integer|exists:users,id',
            'instructions' => 'nullable|array',
            'instructions.*.content' => 'required|string',
            'instructions.*.order_index' => 'nullable|integer|min:0',
            'instructions.*.is_active' => 'nullable|boolean',
            // Per-exam allowed attempt modes (validated against the exam_modes catalog)
            'allowed_modes' => 'nullable|array',
            'allowed_modes.*' => 'string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        try {
            $data = $validator->validated();
            $instructions = $data['instructions'] ?? null;
            unset($data['instructions']);
            $allowedModes = $data['allowed_modes'] ?? null;
            unset($data['allowed_modes']);

            // Canonicalize the academic-year label server-side so API clients
            // and imports can't reintroduce near-duplicate labels ("2017 ec"
            // vs "2017 E.C.") that re-split the department-page year tabs.
            // Whitespace-only input counts as an explicit clear (null).
            if (array_key_exists('academic_year', $data)) {
                $data['academic_year'] = \App\Support\AcademicYear::canonicalValue($data['academic_year']);
            }

            // Derive audience from legacy is_premium when not explicitly provided
            if (! array_key_exists('audience', $data)) {
                $data['audience'] = ($data['is_premium'] ?? true) ? 'premium' : 'public';
            }
            $audienceUserIds = $data['audience_user_ids'] ?? [];
            unset($data['audience_user_ids']);

            $category = \App\Models\ExamCategory::findOrFail($data['category_id']);
            if ($category->is_real_exam && empty($data['password'])) {
                return response()->json(['message' => 'Real exam categories require a password.'], 422);
            }

            // Category mode rules (server-enforced): Quiz = Gaming only,
            // Real Exam = Real Exam Mode only (spec §3/§27).
            $modeCheck = \App\Support\ExamCategoryRules::validateModes($category, $allowedModes);
            if (! $modeCheck['ok']) {
                return response()->json(['message' => $modeCheck['message']], 422);
            }
            $allowedModes = $modeCheck['modes'] ?? $allowedModes;

            // If created_by is not provided or is empty/null, use authenticated user ID
            if (empty($data['created_by']) && auth()->check()) {
                $data['created_by'] = auth()->id();
            }

            // Set is_active to true by default if not provided
            if (! isset($data['is_active'])) {
                $data['is_active'] = true;
            }

            $exam = Exam::create($data);

            // Sync specific-student assignments
            $exam->syncAudienceUsers($audienceUserIds);

            // Persist explicit allowed attempt modes (empty array = category defaults)
            if (is_array($allowedModes)) {
                $exam->syncAllowedModes($allowedModes);
            }

            // Create instructions if provided
            if ($instructions) {
                foreach ($instructions as $index => $instruction) {
                    $exam->instructions()->create([
                        'content' => $instruction['content'],
                        'type' => 'exam',
                        'order_index' => $instruction['order_index'] ?? $index,
                        'is_active' => $instruction['is_active'] ?? true,
                    ]);
                }
            }

            // Update milestone progress if the creator is an encoder
            if ($exam->created_by) {
                Milestone::where('encoder_id', $exam->created_by)
                    ->where('target_type', 'exams')
                    ->where('status', 'active')
                    ->whereDate('period_start', '<=', now())
                    ->whereDate('period_end', '>=', now())
                    ->increment('current_count');
            }

            return new ExamResource($exam->load(['category', 'creator', 'instructions', 'allowedModes']));
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Server Error: '.$e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ], 500);
        }
    }

    /**
     * Exam attempt modes catalog (study / test / gaming / real_state).
     * Consumed by the CMS exam editor and the student mode-selection UI.
     */
    public function modes(): \Illuminate\Http\JsonResponse
    {
        $modes = \App\Models\ExamMode::orderBy('id')
            ->get(['id', 'name', 'description'])
            ->map(function ($m) {
                return [
                    'id' => $m->id,
                    'name' => $m->name,
                    'description' => $m->description,
                    'label' => match ($m->name) {
                        'study' => 'Study Mode',
                        'test' => 'Test Mode',
                        'gaming' => 'Gaming Mode',
                        'real_state' => 'Real Exam Mode',
                        default => ucfirst($m->name),
                    },
                ];
            });

        return response()->json([
            'success' => true,
            'data' => $modes,
        ]);
    }

    /**
     * Effective allowed attempt modes for one exam. Used by the student
     * mode-selection page so the frontend never decides availability itself.
     */
    public function allowedModes($id): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::with(['allowedModes', 'category'])->find($id);

        if (!$exam) {
            return response()->json(['message' => 'Exam not found'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'exam_id' => (int) $id,
                'allowed_modes' => $exam->getAllowedModeNames(),
            ],
        ]);
    }

    /**
     * Create an exam from selected questions.
     * The exam title will be based on the topic name.
     */
    public function createFromQuestions(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_ids' => 'required|array|min:1',
            'question_ids.*' => 'required|exists:questions,id',
            'category_id' => 'required|exists:exam_categories,id',
            'department_id' => 'nullable|exists:departments,id',
            'course_id' => 'nullable|exists:courses,id',
            'password' => 'nullable|string|min:4',
            'total_time' => 'nullable|integer|min:1',
            'is_active' => 'nullable|boolean',
            'is_premium' => 'nullable|boolean',
            'audience' => 'nullable|in:public,premium,tutorial,specific',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        try {
            $questionIds = $request->question_ids;
            $categoryId = $request->category_id;

            // Get the first question to determine the topic
            $firstQuestion = Question::with('topic')->find($questionIds[0]);

            $category = \App\Models\ExamCategory::findOrFail($categoryId);
            if ($category->is_real_exam && empty($request->password)) {
                return response()->json(['message' => 'Real exam categories require a password.'], 422);
            }

            $topicName = $firstQuestion && $firstQuestion->topic
                ? $firstQuestion->topic->topic_name
                : 'General';

            // Create exam title from topic name (MANDATORY)
            $examTitle = $request->exam_title ?? $topicName;

            // Create the exam
            $exam = Exam::create([
                'exam_title' => $examTitle,
                'password' => $request->password,
                'total_time' => $request->total_time ?? 30,
                'category_id' => $categoryId,
                'department_id' => $request->department_id,
                'course_id' => $request->course_id,
                'created_by' => auth()->check() ? auth()->id() : null,
                'is_active' => $request->is_active ?? true,
                'is_premium' => $request->boolean('is_premium', true),
                'audience' => $request->input('audience', $request->boolean('is_premium', true) ? 'premium' : 'public'),
            ]);

            // Add questions to the exam via pivot table
            $attachData = [];
            $orderNumber = 1;
            foreach ($questionIds as $questionId) {
                $attachData[$questionId] = [
                    'order_number' => $orderNumber++,
                    'points' => 1,
                ];
            }
            $exam->questions()->attach($attachData);
            $addedQuestionsCount = count($questionIds);

            // Update milestone progress if the creator is an encoder
            if ($exam->created_by) {
                Milestone::where('encoder_id', $exam->created_by)
                    ->where('target_type', 'exams')
                    ->where('status', 'active')
                    ->whereDate('period_start', '<=', now())
                    ->whereDate('period_end', '>=', now())
                    ->increment('current_count');
            }

            return response()->json([
                'message' => 'Exam created successfully',
                'exam' => new ExamResource($exam->load(['category', 'creator'])),
                'questions_count' => $addedQuestionsCount,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error' => 'Server Error: '.$e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ], 500);
        }
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     */
    public function show($id)
    {
        try {
            $exam = Exam::with(['category', 'creator', 'department', 'course', 'instructions', 'audienceAssignments'])->withCount('questions')->find($id);

            if (!$exam) {
                return response()->json(['message' => 'Exam not found'], 404);
            }

            return new ExamResource($exam);
        } catch (\Exception $e) {
            \Log::error('ExamController::show error: ' . $e->getMessage(), [
                'exam_id' => $id,
                'trace' => $e->getTraceAsString(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve exam',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error'
            ], 500);
        }
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): ExamResource|\Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);

        // Authorization: Only admin, encoder or the creator can update
        $user = $request->user();
        if (!$user || (!$user->hasAnyRole(['admin', 'encoder']) && $exam->created_by !== $user->id)) {
            return response()->json(['message' => 'Unauthorized to update this exam'], 403);
        }

        $validator = Validator::make($request->all(), [
            'exam_title' => 'sometimes|required|string|max:255',
            'academic_year' => 'sometimes|nullable|string|max:255',
            'description' => 'nullable|string',
            'password' => 'sometimes|nullable|string|max:255',
            'total_time' => 'sometimes|required|integer|min:1',
            'passing_percentage' => 'sometimes|nullable|integer|min:0|max:100',
            'category_id' => 'sometimes|required|exists:exam_categories,id',
            'department_id' => 'sometimes|nullable|exists:departments,id',
            'course_id' => 'sometimes|nullable|exists:courses,id',
            'is_active' => 'sometimes|boolean',
            'is_premium' => 'sometimes|boolean',
            // Quiz-specific fields (only meaningful for the 'quiz' category)
            'active_from' => 'nullable|date',
            'active_until' => 'nullable|date|after_or_equal:active_from',
            'league_id' => 'nullable|exists:leagues,id',
            'audience' => 'sometimes|in:public,premium,tutorial,specific',
            'audience_user_ids' => 'nullable|array',
            'audience_user_ids.*' => 'integer|exists:users,id',
            'instructions' => 'nullable|array',
            'instructions.*.id' => 'nullable|integer|exists:instructions,id',
            'instructions.*.content' => 'required|string',
            'instructions.*.order_index' => 'nullable|integer|min:0',
            'instructions.*.is_active' => 'nullable|boolean',
            // Per-exam allowed attempt modes (validated against the exam_modes catalog)
            'allowed_modes' => 'nullable|array',
            'allowed_modes.*' => 'string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();
        $instructions = $data['instructions'] ?? null;
        unset($data['instructions']);
        $allowedModes = array_key_exists('allowed_modes', $data) ? $data['allowed_modes'] : null;
        unset($data['allowed_modes']);

        // Canonicalize the academic-year label server-side (see store()): the
        // CMS picker already sends canonical labels, but bulk API scripts and
        // imports don't have to. Whitespace-only input = explicit clear.
        if (array_key_exists('academic_year', $data)) {
            $data['academic_year'] = \App\Support\AcademicYear::canonicalValue($data['academic_year']);
        }

        // Derive audience from legacy is_premium when not explicitly provided
        if (array_key_exists('is_premium', $data) && ! array_key_exists('audience', $data)) {
            $data['audience'] = $data['is_premium'] ? 'premium' : 'public';
        }
        $audienceUserIds = $data['audience_user_ids'] ?? [];
        unset($data['audience_user_ids']);

        // Category rules on update: mode enforcement + conversion guard.
        // If the category is changing, block conversions that would rewrite
        // the meaning of existing attempt history (spec §24).
        // An exam can sit in no category at all: category_id 0 is the legacy
        // "Uncategorized" sentinel. Category rules only apply when there is a real
        // category to resolve — findOrFail(0) used to make every edit of those
        // exams fail with 404 "ExamCategory not found".
        $targetCategoryId = $data['category_id'] ?? $exam->category_id;
        if ($targetCategoryId) {
            if ($targetCategoryId != $exam->category_id) {
                $newCategory = \App\Models\ExamCategory::findOrFail($targetCategoryId);
                if (\App\Support\ExamCategoryRules::conversionBlocked($exam, $newCategory)) {
                    $attemptCount = $exam->examAttempts()->count();
                    return response()->json([
                        'message' => $attemptCount > 0
                            ? "Cannot change the category of an exam with {$attemptCount} recorded attempt(s) — that would invalidate existing history."
                            : 'Cannot convert this exam between quiz and non-quiz categories.',
                        'error_code' => 'CATEGORY_CONVERSION_BLOCKED',
                    ], 422);
                }
            }

            $category = \App\Models\ExamCategory::findOrFail($targetCategoryId);
            $modeCheck = \App\Support\ExamCategoryRules::validateModes($category, $allowedModes);
            if (! $modeCheck['ok']) {
                return response()->json(['message' => $modeCheck['message']], 422);
            }
            $allowedModes = $modeCheck['modes'] ?? $allowedModes;

        }
        $exam->update($data);

        // Sync specific-student assignments
        $exam->syncAudienceUsers($audienceUserIds);

        // Sync explicit allowed attempt modes (only when the client sent the field;
        // empty array = revert to category defaults)
        if (is_array($allowedModes)) {
            $exam->syncAllowedModes($allowedModes);
        }

        // Sync instructions if provided
        if ($instructions !== null) {
            $existingIds = collect($instructions)->pluck('id')->filter()->values()->all();

            // Delete instructions not in the new list
            $exam->instructions()
                ->whereNotIn('id', $existingIds)
                ->delete();

            // Create or update instructions
            foreach ($instructions as $index => $instruction) {
                if (!empty($instruction['id'])) {
                    // Update existing instruction
                    Instruction::where('id', $instruction['id'])
                        ->where('context_type', Exam::class)
                        ->where('context_id', $exam->id)
                        ->update([
                            'content' => $instruction['content'],
                            'order_index' => $instruction['order_index'] ?? $index,
                            'is_active' => $instruction['is_active'] ?? true,
                        ]);
                } else {
                    // Create new instruction
                    $exam->instructions()->create([
                        'content' => $instruction['content'],
                        'type' => 'exam',
                        'order_index' => $instruction['order_index'] ?? $index,
                        'is_active' => $instruction['is_active'] ?? true,
                    ]);
                }
            }
        }

        return new ExamResource($exam->load(['category', 'creator', 'instructions', 'audienceAssignments', 'allowedModes']));
    }

    /**
     * Update exam settings (e.g. shuffle).
     * PATCH /api/exams/{id}/settings
     */
    public function updateSettings(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'shuffle_questions' => 'sometimes|boolean',
            'question_shuffle_seed' => 'sometimes|nullable|integer',
            'is_active' => 'sometimes|boolean',
            'real_exam_settings' => 'sometimes|array',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $exam = Exam::findOrFail($id);
        
        // Basic ownership check for non-admins
        if ($request->user() && !in_array($request->user()->role()?->first()?->slug, ['admin', 'encoder']) && $exam->created_by !== $request->user()->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $data = $validator->validated();

        // Real-exam settings (protection, watermark, escalation…) merge over
        // the stored config: partial updates never wipe existing keys. The
        // sanitizer validates and drops anything outside the allowlist.
        if (array_key_exists('real_exam_settings', $data)) {
            try {
                $merged = array_merge(
                    is_array($exam->real_exam_settings) ? $exam->real_exam_settings : [],
                    $data['real_exam_settings']
                );
                $data['real_exam_settings'] = \App\Services\RealExam\RealExamSettings::sanitize($merged);
            } catch (\InvalidArgumentException $e) {
                return response()->json(['errors' => ['real_exam_settings' => [$e->getMessage()]]], 422);
            }
        }

        $exam->update($data);

        return response()->json([
            'message' => 'Exam settings updated successfully',
            'data' => new ExamResource($exam)
        ]);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     */
    public function destroy(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);

        // Authorization: Only admin, encoder or the creator can delete
        $user = $request->user();
        if (!$user || (!$user->hasAnyRole(['admin', 'encoder']) && $exam->created_by !== $user->id)) {
            return response()->json(['message' => 'Unauthorized to delete this exam'], 403);
        }

        $exam->delete();

        return response()->json(['message' => 'Exam deleted successfully']);
    }

    /**
     * Get exams by category.
     *
     * @param  int  $categoryId
     */
    public function getByCategory($categoryId, Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        // Resolve category if slug is provided
        if (!is_numeric($categoryId)) {
            $category = ExamCategory::where('slug', $categoryId)->first();
            if (!$category) {
                return response()->json(['success' => false, 'message' => 'Category not found'], 404);
            }
            $categoryId = $category->id;
        } else {
            $validator = Validator::make(['category_id' => $categoryId], [
                'category_id' => 'required|exists:exam_categories,id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }
        }

        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $query = Exam::where('category_id', $categoryId)
            ->with(['category', 'creator', 'department', 'course'])
            ->orderBy('created_at', 'desc');

        if ($request->filled('dept_id')) {
            $query->where('department_id', $request->dept_id);
        }

        // Audience filter
        \App\Services\EntitlementService::applyAudienceFilter($query, $request->user());

        $exams = $query->paginate($perPage);

        return ExamResource::collection($exams);
    }

    public function getByType($type, Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $query = Exam::whereHas('category', function ($q) use ($type) {
            $q->where('slug', $type);
        })
            ->with(['category', 'creator', 'department', 'course'])
            ->orderBy('created_at', 'desc');

        if ($request->filled('dept_id')) {
            $query->where('department_id', $request->dept_id);
        }

        // Audience filter
        \App\Services\EntitlementService::applyAudienceFilter($query, $request->user());

        $exams = $query->paginate($perPage);

        return ExamResource::collection($exams);
    }

    /**
     * Get exams with statistics.
     */
    public function getWithStatistics(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $perPage = $request->query('per_page', 10);
        $query = Exam::withCount(['questions', 'examAttempts'])
            ->with(['category', 'creator', 'department', 'course'])
            ->orderBy('created_at', 'desc');

        if ($request->filled('dept_id')) {
            $query->where('department_id', $request->dept_id);
        }

        // Audience filter
        \App\Services\EntitlementService::applyAudienceFilter($query, $request->user());

        $exams = $query->paginate($perPage);

        return ExamResource::collection($exams);
    }

    /**
     * Search exams by title.
     */
    public function search(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $query = Exam::where('exam_title', 'like', '%'.$request->query.'%')
            ->with(['category', 'creator', 'department', 'course'])
            ->orderBy('created_at', 'desc');

        if ($request->filled('dept_id')) {
            $query->where('department_id', $request->dept_id);
        }

        // Audience filter
        \App\Services\EntitlementService::applyAudienceFilter($query, $request->user());

        $exams = $query->paginate($perPage);

        return ExamResource::collection($exams);
    }

    public function getAvailableExams(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection
    {
        $page = $request->query('page', 1);
        $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
        $deptId = $request->query('dept_id');
        $user = $request->user();
        $cacheKey = 'public_exams_page_' . $page . '_perpage_' . $perPage . '_dept_' . ($deptId ?? 'all') . ($user ? '_u' . $user->id : '_guest');

        $exams = Cache::remember($cacheKey, 300, function () use ($request, $perPage, $deptId, $user) {
            $query = Exam::active()
                ->with(['category', 'creator', 'department', 'course'])
                ->withCount(['questions'])
                ->orderBy('created_at', 'desc');

            if ($deptId) {
                $query->where('department_id', $deptId);
            }

            // Audience filter
            \App\Services\EntitlementService::applyAudienceFilter($query, $user);

            return $query->paginate($perPage);
        });

        return ExamResource::collection($exams);
    }

    /**
     * Get exams with full details including questions.
     *
     * @param  int  $id
     * @return ExamResource
     */
    public function getWithQuestions(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        try {
            $exam = Exam::with([
                'category',
                'creator',
                'department',
                'course',
                'questions.options',
                'questions.topic',
                'questions.course',
                'questions.passage',
                // Universal instruction system: per-question and passage-scoped
                // instructions travel with the payload (answer keys do not).
                'questions.instructions',
                'questions.passage.instructions',
                // Exam-level (general) instructions.
                'instructions',
                // Legacy part/section architecture — still rendered for exams
                // that were built before exam_sections existed.
                'questionGroups.instructions',
                'questionGroups.passage',
                // Parts/sections (headings, instructions, shared material).
                'sections.questions',
            ])->find($id);

            if (! $exam) {
                return response()->json(['message' => 'Exam not found'], 404);
            }

            $questions = $exam->questions ?? collect([]);

            // ── ACCESS: guest budget / department / premium preview ──────
            // The `exam.access` middleware already refused anyone who may not
            // open this exam; the same decision now caps the payload, so
            // locked questions are never serialized (no answer, is_correct or
            // explanation can leak through a direct API call).
            $decision = \App\Services\Exam\ExamAccessService::decide($request, $exam);

            if (! $decision->allowed) {
                return response()->json($decision->denialPayload(), 403);
            }

            $orderedIds = \App\Services\Exam\ExamAccessService::orderedQuestionIds($exam);
            $allowedIds = \App\Services\Exam\ExamAccessService::restrict($decision, $orderedIds);
            $totalQuestions = count($orderedIds);
            $position = array_flip($allowedIds);
            $questions = $questions
                ->filter(fn ($question) => isset($position[$question->id]))
                ->sortBy(fn ($question) => $position[$question->id])
                ->values();

            // SECURITY: Determine if this request is from admin/teacher context
            // (via header or role check). Student-facing responses must NEVER
            // include answer keys, correct options, or explanations.
            $isAdminOrTeacher = \Auth::check() && in_array(\Auth::user()->role ?? '', ['admin', 'teacher', 'encoder']);

            // Build the mapped question payload first, then return it.
            $mapped = $questions->map(function ($question) use ($exam, $isAdminOrTeacher) {
                    $questionData = [
                        'id' => $question->id,
                        'question_text' => $question->question_text,
                        'question_type' => $question->question_type,
                        'topic_id' => $question->topic_id,
                        'points' => $question->pivot->points ?? 1,
                        'order_number' => $question->pivot->order_number ?? 0,
                        'exam_id' => $exam->id,
                        'options' => $question->options ? $question->options->map(function ($option) use ($isAdminOrTeacher) {
                            $optionData = [
                                'id' => $option->id,
                                'option_text' => $option->option_text,
                            ];
                            // SECURITY: Only include is_correct for admin/teacher context
                            if ($isAdminOrTeacher) {
                                $optionData['is_correct'] = $option->is_correct;
                            }
                            return $optionData;
                        }) : [],
                        'course_id' => $question->course_id,
                        'chapter_id' => $question->chapter_id,
                        'sub_topic_id' => $question->sub_topic_id,
                        'difficulty' => $question->difficulty,
                        'domain' => $question->domain,
                        'bloom_level' => $question->bloom_level,
                        'course' => $question->course ? [
                            'id' => $question->course->id,
                            'name' => $question->course->name,
                            'departments' => $question->course->departments->map(fn($d) => ['id' => $d->id, 'name' => $d->name])->toArray(),
                        ] : null,
                        'topic' => $question->topic ? [
                            'id' => $question->topic->id,
                            'topic_name' => $question->topic->topic_name,
                        ] : null,
                        // Universal instructions: what the student should do —
                        // question-scoped first, then passage-scoped. Student-
                        // visible content; no answer-key exposure.
                        'instructions' => $question->instructions
                            ? $question->instructions
                                ->where('is_active', true)
                                ->sortBy('order_index')
                                ->values()
                                ->map(fn ($i) => [
                                    'id' => $i->id,
                                    'content' => $i->content,
                                    'type' => $i->type,
                                    'order_index' => $i->order_index,
                                ])
                                ->values()
                                ->all()
                            : [],
                        'passage' => $question->passage ? [
                            'id' => $question->passage->id,
                            'title' => $question->passage->title,
                            'content' => $question->passage->content,
                            'instructions' => $question->passage->instructions
                                ? $question->passage->instructions
                                    ->where('is_active', true)
                                    ->sortBy('order_index')
                                    ->values()
                                    ->map(fn ($i) => [
                                        'id' => $i->id,
                                        'content' => $i->content,
                                        'type' => $i->type,
                                        'order_index' => $i->order_index,
                                    ])
                                    ->values()
                                    ->all()
                                : [],
                        ] : null,
                    ];

                    return $questionData;
                });

            // Legacy part/section architecture (question_groups). Kept for
            // exams that were built before exam_sections existed.
            $questionGroups = $exam->questionGroups
                ->sortBy('order_index')
                ->map(fn ($group) => [
                    'id' => $group->id,
                    'title' => $group->title,
                    'heading_style' => $group->heading_style ?? 'section',
                    'numbering_style' => $group->numbering_style ?? 'arabic',
                    'instructions' => $group->instructions->first()?->content,
                    'passage_content' => $group->passage?->content,
                    'question_ids' => $group->questions->pluck('id')->toArray(),
                ])
                ->values()
                ->all();

            // Parts/sections built with the exam_sections architecture.
            $sections = $exam->sections
                ->sortBy('order')
                ->map(fn ($section) => [
                    'id' => $section->id,
                    'title' => $section->title,
                    'heading_style' => $section->heading_style,
                    'numbering_style' => $section->numbering_style,
                    'instructions' => $section->instructions,
                    'shared_material_type' => $section->shared_material_type,
                    'shared_material_content' => $section->shared_material_content,
                    'media_references' => $section->media_references,
                    'formatted_heading' => $section->formatted_heading,
                    'question_ids' => $section->questions->pluck('id')->toArray(),
                ])
                ->values()
                ->all();

            // Questions that belong to no part or section are rendered as
            // independent questions after the last section.
            $sectionedQuestionIds = collect($sections)
                ->flatMap(fn ($section) => $section['question_ids'])
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $independentQuestionIds = collect($allowedIds)
                ->map(fn ($id) => (int) $id)
                ->reject(fn ($id) => $sectionedQuestionIds->contains($id))
                ->values()
                ->all();

            $generalInstructions = $exam->instructions
                ->where('type', 'exam')
                ->where('is_active', true)
                ->sortBy('order_index')
                ->pluck('content')
                ->filter()
                ->implode("\n");

            return response()->json([
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'category_id' => $exam->category_id,
                'created_by' => $exam->created_by,
                'created_at' => $exam->created_at,
                'category' => $exam->category,
                'creator' => $exam->creator,
                'has_password' => $exam->password ? true : false,
                'is_active' => $exam->is_active ?? true,
                'is_premium' => $exam->is_premium ?? false,
                'audience' => $exam->audience ?? 'public',
                'total_time' => $exam->total_time,
                'general_instructions' => $generalInstructions !== '' ? $generalInstructions : null,
                'questions' => $mapped,
                'sections' => $sections,
                'question_groups' => $questionGroups,
                'independent_question_ids' => $independentQuestionIds,
                'limit_info' => \App\Services\Exam\ExamAccessService::limitInfo($decision, $allowedIds, $totalQuestions),
            ]);
        } catch (\Throwable $e) {
            Log::error('Error fetching exam questions: '.$e->getMessage(), [
                'exam_id' => $id,
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'message' => 'Failed to fetch exam questions',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }

    /**
     * Get exam dashboard overview.
     */
    public function getDashboardOverview(): \Illuminate\Http\JsonResponse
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

        return response()->json([
            'total_exams' => $totalExams,
            'exams_by_category' => $examsByCategory,
            'exams_by_type' => $examsByType,
            'recent_exams' => ExamResource::collection($recentExams),
            'popular_exams' => ExamResource::collection($popularExams),
        ]);
    }

    /**
     * Get exam with questions combined (full view).
     *
     * @param  int  $id
     */
    public function full(Request $request, $id): \Illuminate\Http\JsonResponse
    {
        try {
            $exam = Exam::with(['category', 'creator', 'department', 'course', 'instructions'])->find($id);

            if (!$exam) {
                \Log::warning('Exam not found in full endpoint', ['exam_id' => $id]);
                return response()->json([
                    'message' => 'Exam not found'
                ], 404);
            }

            // ── ACCESS: same gate as every other question payload (guest
            // budget / department / premium preview) — see getWithQuestions.
            $decision = \App\Services\Exam\ExamAccessService::decide($request, $exam);

            if (! $decision->allowed) {
                return response()->json($decision->denialPayload(), 403);
            }

            $orderedIds = \App\Services\Exam\ExamAccessService::orderedQuestionIds($exam);
            $allowedIds = \App\Services\Exam\ExamAccessService::restrict($decision, $orderedIds);
            $position = array_flip($allowedIds);

            $questions = $exam->questions()
                ->with(['options', 'topic'])
                ->whereIn('questions.id', $allowedIds)
                ->get()
                ->sortBy(fn ($question) => $position[$question->id] ?? PHP_INT_MAX)
                ->values();

            // SECURITY: Determine if this request is from admin/teacher context
            // (via header or role check). Student-facing responses must NEVER
            // include answer keys, correct options, or explanations.
            $isAdminOrTeacher = \Auth::check() && in_array(\Auth::user()->role ?? '', ['admin', 'teacher', 'encoder']);

            $questionsArray = $questions->isEmpty() ? [] : $questions->map(function ($question) use ($exam, $isAdminOrTeacher) {
                $questionData = [
                    'id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'topic_id' => $question->topic_id,
                    'points' => $question->pivot->points ?? 1,
                    'order_number' => $question->pivot->order_number ?? 0,
                    'exam_id' => $exam->id,
                    'options' => $question->options ? $question->options->map(function ($option) use ($isAdminOrTeacher) {
                        $optionData = [
                            'id' => $option->id,
                            'option_text' => $option->option_text,
                        ];
                        // SECURITY: Only include is_correct for admin/teacher context
                        if ($isAdminOrTeacher) {
                            $optionData['is_correct'] = $option->is_correct;
                        }
                        return $optionData;
                    }) : [],
                    'topic' => $question->topic ? [
                        'id' => $question->topic->id,
                        'topic_name' => $question->topic->topic_name,
                    ] : null,
                ];

                // SECURITY: Only include answer/explanation for admin/teacher context
                if ($isAdminOrTeacher) {
                    $questionData['answer'] = $question->answer;
                    $questionData['explanation'] = $question->explanation;
                }

                return $questionData;
            })->toArray();

            return response()->json([
                'exam' => [
                    'id' => $exam->id,
                    'exam_title' => $exam->exam_title,
                    'category_id' => $exam->category_id,
                    'department_id' => $exam->department_id,
                    'created_by' => $exam->created_by,
                    'created_at' => $exam->created_at,
                    'updated_at' => $exam->updated_at,
                    'total_time' => $exam->total_time,
                    'is_active' => $exam->is_active,
                    'is_premium' => $exam->is_premium,
                    'audience' => $exam->audience ?? 'public',
                    'password' => $exam->password ? true : false,
                    'category' => $exam->category,
                    'creator' => $exam->creator,
                ],
                'questions' => $questionsArray
            ]);

        } catch (\Throwable $e) {
            \Log::error('EXAM FULL ENDPOINT ERROR', [
                'exam_id' => $id,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'message' => 'Failed to fetch exam details',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error'
            ], 500);
        }
    }

    /**
     * Get exam performance statistics.
     *
     * @param  int  $id
     */
    public function getPerformanceStatistics($id): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);

        $totalAttempts = ExamAttempt::where('exam_id', $id)->count();
        $completedAttempts = ExamAttempt::where('exam_id', $id)->where('status', 'completed')->count();
        $averageScore = ExamAttempt::where('exam_id', $id)->where('status', 'completed')->avg('score');
        $averageTime = ExamAttempt::where('exam_id', $id)->where('status', 'completed')->avg('time_taken');

        return response()->json([
            'exam' => new ExamResource($exam),
            'total_attempts' => $totalAttempts,
            'completed_attempts' => $completedAttempts,
            'average_score' => round($averageScore ?? 0, 2),
            'average_time' => round($averageTime ?? 0, 2),
        ]);
    }

    /**
     * Get exam results (attempts) for the creator.
     *
     * @param  int  $id
     */
    public function getResults($id, Request $request): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);
        $user = $request->user();

        // Check permission (must be creator or admin)
        if (!$user->hasRole('admin') && $exam->created_by !== $user->id) {
            return response()->json(['message' => 'Unauthorized access'], 403);
        }

        $perPage = $request->query('per_page', 10);
        $attempts = ExamAttempt::where('exam_id', $id)
            ->with(['student:id,name,email'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json([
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
        ]);
    }

    /**
     * Get exams created by a specific user.
     *
     * @param  int  $userId
     */
    public function getByCreator($userId, Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        try {
            $validator = Validator::make(['created_by' => $userId], [
                'created_by' => 'required|exists:users,id',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
            $query = Exam::where('created_by', $userId)
                ->with(['category', 'creator', 'department', 'course'])
                ->orderBy('created_at', 'desc');

            if ($request->filled('dept_id')) {
                $query->where('department_id', $request->dept_id);
            }

            // Audience filter: hide premium/tutorial/specific exams the user cannot access
            \App\Services\EntitlementService::applyAudienceFilter($query, $request->user());

            $exams = $query->paginate($perPage);

            return ExamResource::collection($exams);
        } catch (\Exception $e) {
            \Log::error('ExamController::getByCreator error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve exams by creator',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error'
            ], 500);
        }
    }

    public function getByQuestionCount(Request $request): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'min_questions' => 'nullable|integer|min:0',
                'max_questions' => 'nullable|integer|min:0',
            ]);

            if ($validator->fails()) {
                return response()->json(['errors' => $validator->errors()], 422);
            }

            $query = Exam::with(['category', 'creator'])
                ->withCount('questions');

            if ($request->has('min_questions')) {
                $query->having('questions_count', '>=', $request->min_questions);
            }

            if ($request->has('max_questions')) {
                $query->having('questions_count', '<=', $request->max_questions);
            }

            $perPage = min(max((int) $request->query('per_page', 10), 1), 100);
            $exams = $query->orderBy('questions_count', 'desc')->paginate($perPage);

            return ExamResource::collection($exams);
        } catch (\Exception $e) {
            \Log::error('ExamController::getByQuestionCount error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve exams by question count',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error'
            ], 500);
        }
    }

    /**
     * Get questions with similar topic across exams in the same category.
     *
     * @param  int  $topicId
     * @param  int  $categoryId
     */
    public function getQuestionsByTopicAndCategory($topicId, $categoryId): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(
            ['topic_id' => $topicId, 'category_id' => $categoryId],
            ['topic_id' => 'required|exists:topics,id', 'category_id' => 'required|exists:exam_categories,id']
        );

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topic = Topic::findOrFail($topicId);

        // Get all exams in the same category
        $exams = Exam::where('category_id', $categoryId)
            ->with(['questions.topic'])
            ->get();

        // Filter questions by topic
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

        return response()->json([
            'topic' => [
                'id' => $topic->id,
                'topic_name' => $topic->topic_name,
            ],
            'category_id' => $categoryId,
            'exam_titles' => array_unique($examTitles),
            'total_questions' => count($questions),
            'questions' => $questions,
        ]);
    }

    /**
     * Get all questions from a specific exam title.
     *
     * @param  string  $title
     */
    public function getQuestionsByExamTitle($title): \Illuminate\Http\JsonResponse
    {
        $exams = Exam::where('exam_title', 'like', '%'.$title.'%')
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

        return response()->json([
            'search_title' => $title,
            'matching_exams' => $exams->count(),
            'total_questions' => count($allQuestions),
            'questions' => $allQuestions,
        ]);
    }

    /**
     * Get total questions count grouped by topic for a specific exam.
     *
     * @param  int  $examId
     */
    public function getQuestionsByTopicForExam($examId): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::with(['category'])
            ->findOrFail($examId);

        $topicStats = \DB::table('exam_questions')
            ->join('questions', 'exam_questions.question_id', '=', 'questions.id')
            ->join('topics', 'questions.topic_id', '=', 'topics.id')
            ->where('exam_questions.exam_id', $examId)
            ->select('topics.id as topic_id', 'topics.topic_name')
            ->selectRaw('COUNT(questions.id) as question_count')
            ->groupBy('topics.id', 'topics.topic_name')
            ->orderBy('question_count', 'desc')
            ->get();

        $totalQuestions = $topicStats->sum('question_count');

        return response()->json([
            'exam' => [
                'id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'category' => $exam->category ? $exam->category->name : null,
            ],
            'total_questions' => $totalQuestions,
            'topics' => $topicStats,
        ]);
    }

    /**
     * Get questions with same topic across all exams with count.
     * Returns questions grouped by topic with the count of questions in each exam.
     */
    public function getQuestionsWithSameTopicAcrossExams(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'topic_id' => 'nullable|exists:topics,id',
            'category_id' => 'nullable|exists:exam_categories,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $topicId = $request->topic_id;
        $categoryId = $request->category_id;

        // Get all exams with their questions
        $query = Exam::with(['category', 'questions.topic', 'questions.options']);

        if ($categoryId) {
            $query->where('category_id', $categoryId);
        }

        $exams = $query->get();

        // Group questions by topic across all exams
        $topicQuestions = [];

        foreach ($exams as $exam) {
            foreach ($exam->questions as $question) {
                if (! $question || ! $question->topic) {
                    continue;
                }

                // Filter by topic_id if provided
                if ($topicId && $question->topic_id != $topicId) {
                    continue;
                }

                $topicId = $question->topic->id;
                $topicName = $question->topic->topic_name;

                if (! isset($topicQuestions[$topicId])) {
                    $topicQuestions[$topicId] = [
                        'topic_id' => $topicId,
                        'topic_name' => $topicName,
                        'exams' => [],
                    ];
                }

                // Check if exam already exists in this topic's exams
                $examKey = $exam->id;
                if (! isset($topicQuestions[$topicId]['exams'][$examKey])) {
                    $topicQuestions[$topicId]['exams'][$examKey] = [
                        'exam_id' => $exam->id,
                        'exam_title' => $exam->exam_title,
                        'question_count' => 0,
                        'questions' => [],
                    ];
                }

                $topicQuestions[$topicId]['exams'][$examKey]['question_count']++;
                $topicQuestions[$topicId]['exams'][$examKey]['questions'][] = [
                    'question_id' => $question->id,
                    'question_text' => $question->question_text,
                    'question_type' => $question->question_type,
                    'difficulty_level' => $question->difficulty_level,
                    'points' => $question->points ?? 1,
                    'order_number' => $question->order_number,
                ];
            }
        }

        // Reindex exams array
        foreach ($topicQuestions as &$topic) {
            $topic['exams'] = array_values($topic['exams']);
        }

        return response()->json([
            'topics' => array_values($topicQuestions),
            'total_topics' => count($topicQuestions),
        ]);
    }

    /**
     * Get all unique topics with their question counts across all exams.
     */
    public function getTopicsWithExamCounts(Request $request): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'category_id' => 'nullable|exists:exam_categories,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $categoryId = $request->category_id;

        // Get all exams with their question counts grouped by topic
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

        // Group by topic
        $groupedTopics = [];
        foreach ($topicStats as $stat) {
            $topicId = $stat->topic_id;
            if (! isset($groupedTopics[$topicId])) {
                $groupedTopics[$topicId] = [
                    'topic_id' => $topicId,
                    'topic_name' => $stat->topic_name,
                    'exams' => [],
                ];
            }
            $groupedTopics[$topicId]['exams'][] = [
                'exam_id' => $stat->exam_id,
                'exam_title' => $stat->exam_title,
                'question_count' => (int) $stat->question_count,
            ];
        }

        return response()->json([
            'topics' => array_values($groupedTopics),
            'total_topics' => count($groupedTopics),
        ]);
    }

    /**
     * Get top topics (with most questions) for each exam title in a category.
     *
     * @param  int  $categoryId
     */
    public function getTopTopicsByCategory($categoryId): \Illuminate\Http\JsonResponse
    {
        $validator = Validator::make(['category_id' => $categoryId], [
            'category_id' => 'required|exists:exam_categories,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Get all exams in the category
        $exams = Exam::where('category_id', $categoryId)
            ->with(['category'])
            ->get();

        $result = [];

        foreach ($exams as $exam) {
            $topicStats = \DB::table('exam_questions')
                ->join('questions', 'exam_questions.question_id', '=', 'questions.id')
                ->join('topics', 'questions.topic_id', '=', 'topics.id')
                ->where('exam_questions.exam_id', $exam->id)
                ->select('topics.id as topic_id', 'topics.topic_name')
                ->selectRaw('COUNT(questions.id) as question_count')
                ->groupBy('topics.id', 'topics.topic_name')
                ->orderBy('question_count', 'desc')
                ->limit(5) // Top 5 topics per exam
                ->get();

            $result[] = [
                'exam_id' => $exam->id,
                'exam_title' => $exam->exam_title,
                'total_questions' => $topicStats->sum('question_count'),
                'top_topics' => $topicStats,
            ];
        }

        // Sort by total questions descending
        usort($result, function ($a, $b) {
            return $b['total_questions'] - $a['total_questions'];
        });

        return response()->json([
            'category_id' => $categoryId,
            'exams' => $result,
        ]);
    }

    /**
     * Send exam quiz via Telegram.
     *
     * @param  int  $id
     */
    public function sendViaTelegram(Request $request, $id, TelegramService $telegramService): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::with(['category', 'questions'])
            ->findOrFail($id);

        $userIds = $request->input('user_ids');

        $this->sendTelegramNotification($exam, $telegramService, $userIds);

        return response()->json([
            'message' => 'Telegram notification process initiated for Exam',
        ]);
    }

    /**
     * Send Telegram notification for an Exam to premium students.
     */
    private function sendTelegramNotification($exam, TelegramService $telegramService, $userIds = null)
    {
        // Filter: Active premium users with a registered telegram_chat_id
        $query = User::where('is_premium', true)
            ->where(function ($query) {
                $query->whereNull('premium_expires_at')
                    ->orWhere('premium_expires_at', '>', now());
            })
            ->whereNotNull('telegram_chat_id')
            ->where('telegram_chat_id', '!=', '');

        // If specific user IDs are provided, filter the query further
        if ($userIds && is_array($userIds)) {
            $query->whereIn('id', $userIds);
        }

        $users = $query->get();

        if ($users->isEmpty()) {
            Log::info('No premium users with telegram_chat_id found for exam broadcast.');

            return;
        }

        $message = "<b>🚀 New Quiz Available!</b>\n\n";
        $message .= '📝 <b>Exam Title:</b> '.$exam->exam_title."\n";
        $message .= '❓ <b>Questions:</b> '.$exam->questions()->count()."\n";
        if ($exam->total_time) {
            $message .= '⏱ <b>Time Limit:</b> '.$exam->total_time." minutes\n";
        }
        $message .= '📚 <b>Category:</b> '.($exam->category ? ($exam->category->name ?? $exam->category->category_name) : 'N/A')."\n\n";
        $message .= "<i>Get ahead with our premium challenges!</i>\n";

        // Add link if frontend URL is configured
        $appUrl = config('app.frontend_url') ?? env('NEXT_PUBLIC_FRONTEND_URL') ?? 'https://ofijan.com';
        $message .= "\n<a href=\"{$appUrl}/client/exams/{$exam->id}\">Start Exam Now</a>";

        $successCount = 0;
        foreach ($users as $user) {
            $personalizedMessage = 'Hello <b>'.($user->name ?? 'Premium Student')."</b>,\n\n".$message;
            if ($telegramService->sendMessage($user->telegram_chat_id, $personalizedMessage)) {
                $successCount++;
            }
        }

        Log::info("Telegram broadcast sent to {$successCount} premium users for exam #{$exam->id}.");
    }

    /**
     * Activate an exam.
     *
     * @param  int  $id
     */
    public function activate($id): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);
        $exam->update(['is_active' => true]);

        return response()->json([
            'message' => 'Exam activated successfully',
            'exam' => new ExamResource($exam),
        ]);
    }

    /**
     * Deactivate an exam.
     *
     * @param  int  $id
     */
    public function deactivate($id): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);
        $exam->update(['is_active' => false]);

        return response()->json([
            'message' => 'Exam deactivated successfully',
            'exam' => new ExamResource($exam),
        ]);
    }

    /**
     * Toggle exam active status.
     *
     * @param  int  $id
     */
    public function toggleStatus($id): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);
        $newStatus = ! $exam->is_active;
        $exam->update(['is_active' => $newStatus]);

        return response()->json([
            'message' => $newStatus ? 'Exam activated successfully' : 'Exam deactivated successfully',
            'is_active' => $newStatus,
            'exam' => new ExamResource($exam),
        ]);
    }

    /**
     * Apply the exam's curriculum (course_id) to all linked questions
     * that are currently missing a course_id.
     */
    public function inheritCurriculum($id): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);

        if (!$exam->course_id) {
            return response()->json([
                'message' => 'This exam does not have a course assigned. Set course_id on the exam first.',
            ], 422);
        }

        // Get all question IDs linked to this exam
        $questionIds = \Illuminate\Support\Facades\DB::table('exam_questions')
            ->where('exam_id', $exam->id)
            ->pluck('question_id')
            ->toArray();

        if (empty($questionIds)) {
            return response()->json(['message' => 'No questions in this exam', 'updated_count' => 0]);
        }

        // Update questions that are missing course_id
        $updatedCount = \App\Models\Question::whereIn('id', $questionIds)
            ->whereNull('course_id')
            ->update(['course_id' => $exam->course_id]);

        return response()->json([
            'message' => "{$updatedCount} question(s) updated with course from exam",
            'updated_count' => $updatedCount,
            'course_id' => $exam->course_id,
        ]);
    }

    /**
     * Detect duplicate questions in an exam by text similarity.
     * Uses word-level Jaccard similarity on normalized text.
     */
    public function detectDuplicates($id): \Illuminate\Http\JsonResponse
    {
        $exam = Exam::findOrFail($id);
        $threshold = (float) (request()->input('threshold', 0.7));

        $questions = \Illuminate\Support\Facades\DB::table('exam_questions')
            ->join('questions', 'exam_questions.question_id', '=', 'questions.id')
            ->where('exam_questions.exam_id', $exam->id)
            ->select('questions.id', 'questions.question_text', 'questions.question_type')
            ->get();

        if ($questions->count() < 2) {
            return response()->json(['duplicates' => [], 'total_questions' => $questions->count()]);
        }

        // Normalize text to word sets for Jaccard similarity
        $normalize = function ($text) {
            $text = strtolower($text);
            $text = preg_replace('/[^a-z0-9\s]/', ' ', $text);
            $text = preg_replace('/\s+/', ' ', trim($text));
            return array_unique(explode(' ', $text));
        };

        // Pre-compute word sets
        $wordSets = [];
        foreach ($questions as $q) {
            $wordSets[$q->id] = $normalize($q->question_text);
        }

        // Compare all pairs
        $duplicates = [];
        $qArray = $questions->toArray();
        $count = count($qArray);

        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $a = $wordSets[$qArray[$i]->id];
                $b = $wordSets[$qArray[$j]->id];
                if (empty($a) || empty($b)) continue;

                $intersection = count(array_intersect($a, $b));
                $union = count(array_unique(array_merge($a, $b)));
                $similarity = $union > 0 ? round($intersection / $union, 4) : 0;

                if ($similarity >= $threshold) {
                    $duplicates[] = [
                        'question_a' => [
                            'id' => $qArray[$i]->id,
                            'text' => $qArray[$i]->question_text,
                            'type' => $qArray[$i]->question_type,
                        ],
                        'question_b' => [
                            'id' => $qArray[$j]->id,
                            'text' => $qArray[$j]->question_text,
                            'type' => $qArray[$j]->question_type,
                        ],
                        'similarity' => $similarity,
                    ];
                }
            }
        }

        // Sort by similarity descending
        usort($duplicates, fn($a, $b) => $b['similarity'] <=> $a['similarity']);

        return response()->json([
            'duplicates' => $duplicates,
            'total_questions' => $questions->count(),
            'total_duplicates' => count($duplicates),
            'threshold' => $threshold,
        ]);
    }

    /**
     * Get student's exam attempt progress with question details.
     * Shows how many questions in exam the student attempted and related details.
     *
     * @param  int  $examId
     * @param  int  $userId
     */
    public function getStudentExamAttemptDetails($examId, $userId): \Illuminate\Http\JsonResponse
    {
        try {
            $exam = Exam::with('questions')->findOrFail($examId);

            // Get the student's latest attempt for this exam
            $attempt = ExamAttempt::with('studentAnswers.question')
                ->where('exam_id', $examId)
                ->where('user_id', $userId)
                ->latest('start_time')
                ->first();

            if (! $attempt) {
                return response()->json([
                    'success' => true,
                    'message' => 'No attempt found for this student on this exam',
                    'data' => [
                        'exam' => [
                            'id' => $exam->id,
                            'exam_title' => $exam->exam_title,
                            'total_questions' => $exam->questions->count(),
                        ],
                        'attempt' => null,
                        'questions_attempted' => 0,
                        'questions_total' => $exam->questions->count(),
                        'completion_percentage' => 0,
                    ],
                ]);
            }

            // Get all questions in the exam
            $examQuestions = $exam->questions;
            $totalQuestions = $examQuestions->count();

            // Get questions the student answered in this attempt
            $answeredQuestionIds = $attempt->studentAnswers->pluck('question_id')->toArray();
            $questionsAttempted = count($answeredQuestionIds);

            // Calculate completion percentage
            $completionPercentage = $totalQuestions > 0
                ? round(($questionsAttempted / $totalQuestions) * 100, 2)
                : 0;

            // Build question details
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

            // Calculate statistics
            $correctAnswers = $attempt->studentAnswers->where('is_correct', true)->count();
            $wrongAnswers = $attempt->studentAnswers->where('is_correct', false)->count();
            $totalPoints = $attempt->studentAnswers->sum('points');

            return response()->json([
                'success' => true,
                'data' => [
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
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('ExamController::getStudentExamAttemptDetails error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load exam attempt details',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }
    }

    /**
     * Get all student attempts for an exam (admin view).
     *
     * @param  int  $examId
     */
    public function getExamStudentAttempts($examId): \Illuminate\Http\JsonResponse
    {
        try {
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

            return response()->json([
                'success' => true,
                'data' => [
                    'exam' => [
                        'id' => $exam->id,
                        'exam_title' => $exam->exam_title,
                        'total_questions' => $totalQuestions,
                    ],
                    'total_attempts' => $attempts->count(),
                    'attempts' => $formattedAttempts,
                ],
            ]);
        } catch (\Exception $e) {
            \Log::error('ExamController::getExamStudentAttempts error: '.$e->getMessage());

            return response()->json([
                'success' => false,
                'message' => 'Failed to load exam attempts',
                'error' => config('app.debug') ? $e->getMessage() : 'Server error',
            ], 500);
        }
    }
}
