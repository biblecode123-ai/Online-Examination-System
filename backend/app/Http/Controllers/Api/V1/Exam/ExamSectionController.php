<?php

namespace App\Http\Controllers\Api\V1\Exam;

use App\Http\Controllers\Controller;
use App\Http\Resources\ExamSectionResource;
use App\Models\Exam;
use App\Models\ExamSection;
use App\Models\User;
use App\Services\Exam\ExamStructureService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExamSectionController extends Controller
{
    /**
     * GET /exams/{exam}/structure
     *
     * The complete structure of an exam: general instructions, the parts and
     * sections with their instructions, shared material and questions, plus
     * the independent questions.
     */
    public function structure(Request $request, int $examId): JsonResponse
    {
        $exam = $this->examFor($request, $examId);

        return response()->json([
            'success' => true,
            'message' => 'Exam structure loaded.',
            'data' => ExamStructureService::structure($exam),
        ]);
    }

    /**
     * PUT /exams/{exam}/structure
     *
     * Persist the whole structure in one transaction: general instructions,
     * parts/sections, their shared material and the question associations.
     */
    public function saveStructure(Request $request, int $examId): JsonResponse
    {
        $exam = $this->examFor($request, $examId);

        $validated = $request->validate([
            'instructions' => 'nullable|string|max:20000',
            'sections' => 'present|array|max:' . ExamStructureService::MAX_SECTIONS,
            'sections.*.id' => 'nullable|integer',
            'sections.*.heading_style' => 'required|in:' . implode(',', ExamStructureService::HEADING_STYLES),
            'sections.*.numbering_style' => 'required|in:' . implode(',', ExamStructureService::NUMBERING_STYLES),
            'sections.*.title' => 'required|string|max:255',
            'sections.*.instructions' => 'nullable|string|max:20000',
            'sections.*.shared_material_type' => 'required|in:' . implode(',', ExamStructureService::SHARED_MATERIAL_TYPES),
            'sections.*.shared_material_content' => 'nullable|string|max:50000',
            'sections.*.media_references' => 'nullable|array',
            'sections.*.question_ids' => 'nullable|array',
            'sections.*.question_ids.*' => 'integer|exists:questions,id',
            'independent_question_ids' => 'nullable|array',
            'independent_question_ids.*' => 'integer|exists:questions,id',
        ]);

        $structure = ExamStructureService::save($exam, $validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Exam structure saved.',
            'data' => $structure,
        ]);
    }

    /**
     * POST /exams/{exam}/sections/media
     *
     * Upload a shared file (diagram, image, chart) for a part or section.
     * The file type and size are validated here — the client never decides
     * what ends up on the server.
     */
    public function uploadMedia(Request $request, int $examId): JsonResponse
    {
        $exam = $this->examFor($request, $examId);

        $request->validate([
            'file' => 'required|file|mimes:jpg,jpeg,png,webp,gif,pdf|max:5120',
        ]);

        $file = $request->file('file');

        $name = time() . '_' . \Illuminate\Support\Str::random(8) . '.' . $file->getClientOriginalExtension();
        $path = $file->storeAs('exam_media', $name, 'public');

        return response()->json([
            'success' => true,
            'message' => 'File uploaded.',
            'data' => [
                'path' => $path,
                'url' => rtrim((string) config('app.url'), '/') . '/storage/' . $path,
                'name' => $file->getClientOriginalName(),
                'mime' => $file->getClientMimeType(),
                'size' => $file->getSize(),
            ],
        ], 201);
    }

    /**
     * Store a newly created section for an exam.
     */
    public function store(Request $request, int $examId): JsonResponse
    {
        $exam = $this->examFor($request, $examId);

        $validated = $request->validate([
            'heading_style' => 'required|in:' . implode(',', ExamStructureService::HEADING_STYLES),
            'numbering_style' => 'required|in:' . implode(',', ExamStructureService::NUMBERING_STYLES),
            'title' => 'required|string|max:255',
            'instructions' => 'nullable|string|max:20000',
            'shared_material_type' => 'required|in:' . implode(',', ExamStructureService::SHARED_MATERIAL_TYPES),
            'shared_material_content' => 'nullable|string|max:50000',
            'media_references' => 'nullable|array',
            'order' => 'nullable|integer|min:0',
        ]);

        $order = $validated['order'] ?? ((int) $exam->sections()->max('order') + 1);

        $section = $exam->sections()->create([
            'heading_style' => $validated['heading_style'],
            'numbering_style' => $validated['numbering_style'],
            'title' => $validated['title'],
            'instructions' => $validated['instructions'] ?? null,
            'shared_material_type' => $validated['shared_material_type'],
            'shared_material_content' => $validated['shared_material_content'] ?? null,
            'media_references' => $validated['media_references'] ?? null,
            'order' => $order,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Section created successfully.',
            'data' => new ExamSectionResource($section->load('questions')),
        ], 201);
    }

    /**
     * Update the specified section.
     */
    public function update(Request $request, int $examId, int $sectionId): JsonResponse
    {
        $exam = $this->examFor($request, $examId);
        $section = $exam->sections()->findOrFail($sectionId);

        $validated = $request->validate([
            'heading_style' => 'sometimes|required|in:' . implode(',', ExamStructureService::HEADING_STYLES),
            'numbering_style' => 'sometimes|required|in:' . implode(',', ExamStructureService::NUMBERING_STYLES),
            'title' => 'sometimes|required|string|max:255',
            'instructions' => 'nullable|string|max:20000',
            'shared_material_type' => 'sometimes|required|in:' . implode(',', ExamStructureService::SHARED_MATERIAL_TYPES),
            'shared_material_content' => 'nullable|string|max:50000',
            'media_references' => 'nullable|array',
            'order' => 'sometimes|required|integer|min:0',
        ]);

        $section->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Section updated successfully.',
            'data' => new ExamSectionResource($section->fresh('questions')),
        ]);
    }

    /**
     * Remove the specified section. The questions of the section stay in the
     * exam — they are never deleted with the section.
     */
    public function destroy(Request $request, int $examId, int $sectionId): JsonResponse
    {
        $exam = $this->examFor($request, $examId);
        $section = $exam->sections()->findOrFail($sectionId);

        $section->delete();

        return response()->json([
            'success' => true,
            'message' => 'Section deleted successfully.',
        ]);
    }

    /**
     * Reorder sections for an exam.
     */
    public function reorder(Request $request, int $examId): JsonResponse
    {
        $exam = $this->examFor($request, $examId);

        $validated = $request->validate([
            'section_orders' => 'required|array',
            'section_orders.*.section_id' => 'required|integer|exists:exam_sections,id',
            'section_orders.*.order' => 'required|integer|min:0',
        ]);

        DB::transaction(function () use ($validated, $exam) {
            foreach ($validated['section_orders'] as $item) {
                $exam->sections()
                    ->where('id', $item['section_id'])
                    ->update(['order' => $item['order']]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Sections reordered successfully.',
        ]);
    }

    /**
     * Add a question to a section.
     *
     * A question that is already part of the exam (as an independent
     * question) moves into the section; a question that already sits in
     * another section of the same exam is rejected.
     */
    public function addQuestion(Request $request, int $sectionId): JsonResponse
    {
        $section = ExamSection::findOrFail($sectionId);
        $exam = $section->exam;

        $this->authorizeManage($request, $exam);

        $validated = $request->validate([
            'question_id' => 'required|integer|exists:questions,id',
            'order' => 'nullable|integer|min:0',
        ]);

        $questionId = (int) $validated['question_id'];

        if ($section->questions()->where('question_id', $questionId)->exists()) {
            throw ValidationException::withMessages([
                'question_id' => 'This question is already part of the section.',
            ]);
        }

        $inAnotherSection = DB::table('section_questions as sq')
            ->join('exam_sections as es', 'sq.section_id', '=', 'es.id')
            ->where('es.exam_id', $exam->id)
            ->where('sq.question_id', $questionId)
            ->exists();

        if ($inAnotherSection) {
            throw ValidationException::withMessages([
                'question_id' => 'This question already belongs to another part or section of this exam.',
            ]);
        }

        $order = $validated['order'] ?? ((int) $section->questions()->max('order') + 1);

        $section->questions()->attach($questionId, ['order' => $order]);

        // The question is now part of the exam.
        if (! DB::table('exam_questions')->where('exam_id', $exam->id)->where('question_id', $questionId)->exists()) {
            $exam->questions()->attach($questionId, [
                'order_number' => ((int) DB::table('exam_questions')->where('exam_id', $exam->id)->max('order_number') ?? 0) + 1,
                'points' => \App\Models\Question::where('id', $questionId)->value('points') ?? 1,
            ]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Question added to section successfully.',
        ]);
    }

    /**
     * Remove a question from a section. The question itself is kept and
     * stays part of the exam.
     */
    public function removeQuestion(Request $request, int $sectionId, int $questionId): JsonResponse
    {
        $section = ExamSection::findOrFail($sectionId);
        $exam = $section->exam;

        $this->authorizeManage($request, $exam);

        $section->questions()->detach($questionId);

        return response()->json([
            'success' => true,
            'message' => 'Question removed from section successfully.',
        ]);
    }

    /**
     * Reorder questions within a section.
     */
    public function reorderQuestions(Request $request, int $sectionId): JsonResponse
    {
        $section = ExamSection::findOrFail($sectionId);
        $exam = $section->exam;

        $this->authorizeManage($request, $exam);

        $validated = $request->validate([
            'question_orders' => 'required|array',
            'question_orders.*.question_id' => 'required|integer|exists:questions,id',
            'question_orders.*.order' => 'required|integer|min:0',
        ]);

        DB::transaction(function () use ($validated, $section) {
            foreach ($validated['question_orders'] as $item) {
                $section->questions()->updateExistingPivot($item['question_id'], ['order' => $item['order']]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Questions reordered successfully.',
        ]);
    }

    /**
     * Load the exam and make sure the acting user may manage it and that
     * the exam is not locked by a started examination.
     */
    private function examFor(Request $request, int $examId): Exam
    {
        $exam = Exam::findOrFail($examId);

        $this->authorizeManage($request, $exam);

        $lockReason = ExamStructureService::lockReason($exam);

        if ($lockReason !== null) {
            abort(423, $lockReason);
        }

        return $exam;
    }

    /**
     * A teacher may only manage their own exams; admins and encoders may
     * manage every exam.
     */
    private function authorizeManage(Request $request, Exam $exam): void
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401, 'Authentication required.');
        }

        if ($user->id === (int) $exam->created_by) {
            return;
        }

        $role = method_exists($user, 'role')
            ? (optional($user->role()->first())->slug ?? (string) $user->role)
            : (string) $user->role;

        if (in_array($role, ['admin', 'encoder'], true)) {
            return;
        }

        abort(403, 'You are not allowed to manage this exam.');
    }
}
