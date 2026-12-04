<?php

namespace App\Http\Controllers;

use App\Models\Department;
use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Topic;
use App\Models\ExamCategory;
use App\Models\TeacherStudent;
use App\Services\RealExam\RealExamPasswordService;
use App\Services\RealExam\RealExamService;
use App\Support\ExamLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class TeacherExamController extends Controller
{
    /**
     * List exams created by the authenticated teacher.
     */
    public function index(Request $request)
    {
        $teacher = $request->user();

        $exams = Exam::where('created_by', $teacher->id)
            ->with(['category:id,name,slug', 'department:id,name', 'questions'])
            ->withCount(['questions', 'examAttempts'])
            ->orderBy('created_at', 'desc')
            ->paginate($request->get('per_page', 10));

        return response()->json($exams);
    }

    /**
     * Create a new exam (optionally with questions).
     */
    public function store(Request $request)
    {
        // The teacher workflow creates REAL EXAMS ONLY (spec §3/§4):
        // any other category (Study/Test/Gaming/…) is rejected here —
        // admins/encoders keep the generic /exams CRUD for those.
        $realCategory = $this->realExamCategory();
        if (! $realCategory) {
            return response()->json([
                'message' => 'The Real Exam category is not configured.',
            ], 500);
        }

        $validated = $request->validate([
            'exam_title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:exam_categories,id',
            // Teacher exams are always scoped to one department: the exam is
            // only visible to the students of that department and the backend
            // refuses assignments across departments.
            'department_id' => 'required|integer|exists:departments,id',
            'passing_percentage' => 'nullable|integer|min:0|max:100',
            'total_time' => 'required|integer|min:1',
            'password' => 'required|string|min:4|max:255',
            'is_active' => 'boolean',
            'questions' => 'nullable|array',
            'questions.*.question_text' => 'required_with:questions|string',
            'questions.*.question_type' => 'required_with:questions|in:multiple_choice,true_false,matching,essay,blank',
            'questions.*.topic_id' => 'nullable|exists:topics,id',
            'questions.*.explanation' => 'nullable|string',
            'questions.*.points' => 'integer|min:1',
            'questions.*.options' => 'required_if:questions.*.question_type,multiple_choice|required_if:questions.*.question_type,true_false|array',
            'questions.*.options.*.option_text' => 'required_with:questions.*.options|string',
            'questions.*.options.*.is_correct' => 'required_with:questions.*.options|boolean',
            'questions.*.answer' => 'required_if:questions.*.question_type,blank|string',
            'questions.*.passage_id' => 'nullable|exists:passages,id',
        ]);

        $category = ExamCategory::find($validated['category_id']);
        $isRealExamCategory = $category && (
            (bool) ($category->is_real_exam ?? false)
            || in_array(strtolower((string) $category->slug), ['real-exam', 'realexam'], true)
        );

        // Product rule: teachers create Real Exam category exams only (the CMS
        // /teacher/exams/create page enforces the same thing client-side).
        if (! $isRealExamCategory) {
            return response()->json([
                'message' => 'Teachers can only create exams in the Real Exam category.',
            ], 422);
        }

        // Real exams are password-gated — same rule as ExamController::store.
        if (empty($validated['password'])) {
            return response()->json(['message' => 'Real exam categories require a password.'], 422);
        }
        $teacher = $request->user();

        // The department must belong to the exam category and must be one the
        // teacher is actually allowed to teach.
        $departmentError = $this->assertTeacherDepartment(
            $teacher->id,
            $category,
            (int) $validated['department_id']
        );
        if ($departmentError) {
            return $departmentError;
        }

        $exam = DB::transaction(function () use ($validated, $teacher) {
            $exam = Exam::create([
                'exam_title' => $validated['exam_title'],
                'description' => $validated['description'] ?? null,
                'category_id' => $validated['category_id'],
                'department_id' => $validated['department_id'] ?? null,
                'passing_percentage' => $validated['passing_percentage'] ?? null,
                'total_time' => $validated['total_time'],
                'password' => $validated['password'] ?? null,
                // Exam's legacy default is is_premium=true, and the model's
                // creating hook turns that into audience='premium' — which hides
                // the exam from ordinary students on GET /api/v1/exams (the
                // catalogue the Online Examination System reads). Teacher exams
                // are ordinary department exams, so pin them to public.
                'is_premium' => false,
                'audience' => 'public',
                'is_active' => $validated['is_active'] ?? true,
                'created_by' => $teacher->id,
                // Teacher-created Real Exams start as 'ready': students can see
                // and hold the assignment, but cannot open the attempt until the
                // teacher changes the status to 'started'.
                'lifecycle_status' => Exam::LIFECYCLE_READY,
                'lifecycle_changed_at' => now(),
            ]);

            // Exam access password: one-way hash only (never the legacy
            // plaintext column), and the exam enters the lifecycle as draft.
            RealExamPasswordService::setPassword($exam, $validated['password']);
            $exam->forceFill(['lifecycle_status' => ExamLifecycle::DRAFT])->save();

            // Only process questions if they are provided and not empty
            if (!empty($validated['questions'])) {
                foreach ($validated['questions'] as $index => $questionData) {
                    $question = Question::create([
                        'question_text' => $questionData['question_text'],
                        'question_type' => $questionData['question_type'],
                        'topic_id' => $questionData['topic_id'] ?? null,
                        'explanation' => $questionData['explanation'] ?? null,
                        'answer' => $questionData['answer'] ?? null,
                        'points' => $questionData['points'] ?? 1,
                        'created_by' => $teacher->id,
                        'approved' => true,
                        'passage_id' => $questionData['passage_id'] ?? null,
                    ]);

                    // Link question to exam via pivot table
                    $exam->questions()->attach($question->id, [
                        'order_number' => $index + 1,
                        'points' => $questionData['points'] ?? 1,
                    ]);

                    if (isset($questionData['options'])) {
                        foreach ($questionData['options'] as $optionData) {
                            QuestionOption::create([
                                'question_id' => $question->id,
                                'option_text' => $optionData['option_text'],
                                'is_correct' => $optionData['is_correct'] ?? false,
                            ]);
                        }
                    }
                }
            }

            return $exam->load(['questions.options', 'category', 'department:id,name']);
        });

        return response()->json([
            'message' => 'Exam created successfully',
            'exam' => $exam,
        ], 201);
    }

    /**
     * Get a single exam with full question details.
     */
    public function show(Request $request, $id)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $id)
            ->where('created_by', $teacher->id)
            ->with(['category', 'department:id,name', 'questions.options', 'questions.topic'])
            ->firstOrFail();

        return response()->json(['exam' => $exam]);
    }

    /**
     * Update exam details (title, time, status, etc.).
     */
    public function update(Request $request, $id)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $id)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        if (ExamLifecycle::isGoverned($exam)
            && in_array($exam->lifecycle_status, [ExamLifecycle::STARTED, ExamLifecycle::COMPLETED], true)) {
            return response()->json([
                'message' => 'This exam has already been started; its configuration is locked.',
            ], 409);
        }

        $validated = $request->validate([
            'exam_title' => 'string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'exists:exam_categories,id',
            'department_id' => 'required|integer|exists:departments,id',
            'total_time' => 'integer|min:1',
            'passing_percentage' => 'nullable|integer|min:0|max:100',
            'password' => 'nullable|string|min:4|max:255',
            'is_active' => 'boolean',
            'real_exam_settings' => 'nullable|array',
        ]);

        // The exam may not be moved to a department the teacher does not teach,
        // and never to a department outside the exam category.
        $category = ExamCategory::find($validated['category_id'] ?? $exam->category_id);
        $departmentError = $this->assertTeacherDepartment(
            $teacher->id,
            $category,
            (int) $validated['department_id']
        );
        if ($departmentError) {
            return $departmentError;
        }

        // Password changes go through the hash service, never plaintext.
        if (array_key_exists('password', $validated)) {
            RealExamPasswordService::setPassword($exam, $validated['password']);
            unset($validated['password']);
        }

        // Real Exam protection settings are stored as JSON on the exam; the
        // teacher may only change them on their own exam.
        if (array_key_exists('real_exam_settings', $validated)) {
            $existing = is_array($exam->real_exam_settings) ? $exam->real_exam_settings : [];
            $exam->real_exam_settings = array_merge($existing, (array) $validated['real_exam_settings']);
            unset($validated['real_exam_settings']);
        }

        $exam->update($validated);

        return response()->json([
            'message' => 'Exam updated successfully',
            'exam' => $exam->fresh(['category', 'department:id,name', 'questions']),
        ]);
    }

    /**
     * Departments the teacher is allowed to target: the departments of the
     * students registered on their list. Matching is done by id *and* by
     * name, because the same department exists once per exam category (a
     * teacher whose students sit in "Computer Science" of the Study category
     * may still create a Real Exam for "Computer Science" of the Real Exam
     * category).
     *
     * @return array{0: array<int, int>, 1: array<int, string>}
     */
    private function teacherDepartmentScope(int $teacherId): array
    {
        $ids = [];
        $names = [];

        $students = TeacherStudent::query()
            ->where('teacher_students.teacher_id', $teacherId)
            ->join('users', 'users.id', '=', 'teacher_students.student_id')
            ->whereNotNull('users.department_id')
            ->leftJoin('departments', 'departments.id', '=', 'users.department_id')
            ->select('users.department_id', 'departments.name as department_name')
            ->distinct()
            ->get();

        foreach ($students as $student) {
            if ($student->department_id) {
                $ids[] = (int) $student->department_id;
            }
            if ($student->department_name) {
                $names[] = mb_strtolower(trim((string) $student->department_name));
            }
        }

        return [array_values(array_unique($ids)), array_values(array_unique($names))];
    }

    /**
     * Validate the department a teacher wants to attach to an exam.
     * Returns an error response when the department is not allowed, null when
     * it is.
     *
     * Rules:
     *  - a teacher who already has students may only target the departments
     *    of those students (matched by id or by name);
     *  - a teacher without students may target any department of the exam
     *    category (bootstrap case) or a legacy department that has no
     *    category assigned.
     */
    private function assertTeacherDepartment(int $teacherId, ?ExamCategory $category, int $departmentId)
    {
        $department = Department::find($departmentId);

        if (! $department) {
            return response()->json([
                'message' => 'The selected department does not exist.',
            ], 422);
        }

        [$allowedIds, $allowedNames] = $this->teacherDepartmentScope($teacherId);

        $inCategory = $category
            && (int) $department->exam_category_id === (int) $category->id;
        $unclassified = $department->exam_category_id === null;
        $teaches = in_array((int) $department->id, $allowedIds, true)
            || in_array(mb_strtolower(trim((string) $department->name)), $allowedNames, true);

        if ($allowedIds !== [] || $allowedNames !== []) {
            if (! $teaches) {
                return response()->json([
                    'message' => 'You can only create exams for the departments of your own students.',
                ], 403);
            }

            return null;
        }

        if (! $inCategory && ! $unclassified && ! $teaches) {
            return response()->json([
                'message' => 'The selected department does not belong to the Real Exam category.',
            ], 422);
        }

        return null;
    }

    /**
     * Delete exam (soft delete). Only eligible unassigned drafts may be
     * removed: an exam with student assignments or examination history must
     * be closed/archived instead, so results are never orphaned.
     */
    public function destroy(Request $request, $id)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $id)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $hasAssignments = \App\Models\ExamStudent::where('exam_id', $exam->id)
            ->where('is_active', true)
            ->exists();

        $hasAttempts = $exam->examAttempts()->exists();

        if ($hasAssignments || $hasAttempts) {
            return response()->json([
                'message' => 'This exam cannot be deleted: '
                    . ($hasAssignments ? 'students are assigned to it' : 'it has examination history')
                    . '. Close or archive it instead to preserve results.',
            ], 422);
        }

        $exam->delete();

        return response()->json(['message' => 'Exam deleted successfully']);
    }

    /**
     * Change the exam lifecycle status (draft/ready/started/completed/
     * cancelled/archived). Only the teacher who created the exam (or an
     * admin) may transition it, and only along the legal workflow edges.
     * Status changes never delete attempts — cancellation, closure and
     * archiving all preserve examination history.
     */
    public function updateStatus(Request $request, $id)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $id)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $validated = $request->validate([
            'status' => 'required|string|in:' . implode(',', array_keys(Exam::LIFECYCLE_TRANSITIONS)),
        ]);

        $target = $validated['status'];

        if ($target === $exam->lifecycle_status) {
            return response()->json([
                'message' => 'Exam is already ' . $target . '.',
                'exam' => $exam->only(['id', 'exam_title', 'lifecycle_status']),
            ]);
        }

        if (! $exam->canTransitionTo($target)) {
            return response()->json([
                'message' => 'Cannot change status from "' . $exam->lifecycle_status . '" to "' . $target . '".',
                'allowed' => Exam::LIFECYCLE_TRANSITIONS[$exam->lifecycle_status] ?? [],
            ], 422);
        }

        $from = (string) $exam->lifecycle_status;

        $exam->update([
            'lifecycle_status' => $target,
            'lifecycle_changed_at' => now(),
        ]);

        try {
            \App\Models\UserActivityLog::create([
                'user_id' => $teacher->id,
                'activity_type' => 'exam_lifecycle_changed',
                'description' => 'Exam "' . $exam->exam_title . '" status: ' . $from . ' -> ' . $target,
                'reference_id' => $exam->id,
                'metadata' => [
                    'from' => $from,
                    'to' => $target,
                ],
            ]);
        } catch (\Exception $e) {
            \Log::warning('exam_lifecycle_log_failed', ['error' => $e->getMessage()]);
        }

        return response()->json([
            'message' => 'Exam status updated to "' . $target . '".',
            'exam' => $exam->fresh()->only(['id', 'exam_title', 'lifecycle_status', 'lifecycle_changed_at', 'is_active']),
        ]);
    }

    /**
     * Add questions to an existing exam.
     */
    public function addQuestions(Request $request, $examId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $validated = $request->validate([
            'questions' => 'required|array|min:1',
            'questions.*.question_text' => 'required|string',
            'questions.*.question_type' => 'required|in:multiple_choice,true_false,matching,essay,blank',
            'questions.*.topic_id' => 'nullable|exists:topics,id',
            'questions.*.explanation' => 'nullable|string',
            'questions.*.points' => 'integer|min:1',
            'questions.*.options' => 'array',
            'questions.*.options.*.option_text' => 'required_with:questions.*.options|string',
            'questions.*.options.*.is_correct' => 'required_with:questions.*.options|boolean',
            'questions.*.answer' => 'nullable|string',
            'questions.*.passage_id' => 'nullable|exists:passages,id',
        ]);

        $created = DB::transaction(function () use ($validated, $teacher, $exam) {
            $lastOrder = \DB::table('exam_questions')->where('exam_id', $exam->id)->max('order_number') ?? 0;
            $questions = [];

            foreach ($validated['questions'] as $index => $questionData) {
                $question = Question::create([
                    'question_text' => $questionData['question_text'],
                    'question_type' => $questionData['question_type'],
                    'topic_id' => $questionData['topic_id'] ?? null,
                    'explanation' => $questionData['explanation'] ?? null,
                    'answer' => $questionData['answer'] ?? null,
                    'points' => $questionData['points'] ?? 1,
                    'created_by' => $teacher->id,
                    'approved' => true,
                    'passage_id' => $questionData['passage_id'] ?? null,
                ]);

                // Link to exam via pivot table
                $exam->questions()->attach($question->id, [
                    'order_number' => $lastOrder + $index + 1,
                    'points' => $questionData['points'] ?? 1,
                ]);

                // NEW: Handle options saving (was missing before)
                if (isset($questionData['options']) && !empty($questionData['options'])) {
                    foreach ($questionData['options'] as $optionData) {
                        QuestionOption::create([
                            'question_id' => $question->id,
                            'option_text' => $optionData['option_text'],
                            'is_correct' => $optionData['is_correct'] ?? false,
                        ]);
                    }
                }

                $questions[] = $question->fresh('options');
            }

            return $questions;
        });

        return response()->json([
            'message' => 'Questions added successfully',
            'questions' => $created,
        ], 201);
    }

    /**
     * Remove a question from an exam.
     */
    public function removeQuestion(Request $request, $examId, $questionId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $exam->questions()->detach($questionId);

        return response()->json(['message' => 'Question removed from exam']);
    }

    /**
     * Update exam total_time (for real-time time changes).
     */
    public function updateTime(Request $request, $examId)
    {
        $teacher = $request->user();

        $exam = Exam::where('id', $examId)
            ->where('created_by', $teacher->id)
            ->firstOrFail();

        $validated = $request->validate([
            'total_time' => 'required|integer|min:1',
        ]);

        $exam->update($validated);

        return response()->json([
            'message' => 'Exam time updated successfully',
            'exam_id' => $exam->id,
            'total_time' => $exam->total_time,
        ]);
    }

    /**
     * Get available topics for creating questions.
     */
    public function getTopics(Request $request)
    {
        $topics = Topic::where('is_active', true)
            ->select('id', 'topic_name')
            ->orderBy('topic_name')
            ->paginate(10); // eager:ok

        return response()->json(['topics' => $topics]);
    }

    /**
     * Get available exam categories.
     */
    public function getCategories(Request $request)
    {
        $categories = ExamCategory::select('id', 'name', 'slug', 'is_real_exam')
            ->orderBy('name')
            ->get(); 

        return response()->json(['categories' => $categories]);
    }

    /** Canonical real-exam category (slug first, flag fallback). */
    private function realExamCategory(): ?ExamCategory
    {
        $bySlug = ExamCategory::where('slug', 'real-exam')->first();
        if ($bySlug) {
            return $bySlug;
        }

        try {
            return ExamCategory::where('is_real_exam', true)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Get questions by topic for teacher.
     */
    public function getTopicQuestions(Request $request, $topicId)
    {
        $validator = Validator::make(['topic_id' => $topicId], [
            'topic_id' => 'required|exists:topics,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $perPage = min(max((int) $request->input('per_page', 50), 1), 100);
        $questions = Question::where('topic_id', $topicId)
            ->with(['topic', 'options', 'createdBy'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return response()->json($questions);
    }
}
