<?php

namespace App\Http\Controllers\Api\V1\Question;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\Question;
use App\Models\QuestionGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class QuestionGroupController extends BaseController
{
    /**
     * Valid heading styles.
     */
    private const VALID_HEADING_STYLES = ['part', 'section', 'custom'];

    /**
     * Valid numbering styles.
     */
    private const VALID_NUMBERING_STYLES = ['roman', 'arabic', 'none'];

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $query = QuestionGroup::query();

        if ($request->has('exam_id')) {
            $query->where('exam_id', $request->exam_id);
        }

        $groups = $query->orderBy('order_index')->get();
        return $this->successResponse($groups, 'Question groups retrieved successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'exam_id' => 'required|exists:exams,id',
            'title' => 'required|string',
            'description' => 'nullable|string',
            'order_index' => 'nullable|integer',
            'heading_style' => 'nullable|in:' . implode(',', self::VALID_HEADING_STYLES),
            'numbering_style' => 'nullable|in:' . implode(',', self::VALID_NUMBERING_STYLES),
            'passage_id' => 'nullable|exists:passages,id',
            'instructions' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $exam = Exam::findOrFail($request->exam_id);

        // Check if exam has active attempts
        if ($this->hasActiveAttempts($exam->id)) {
            return $this->errorResponse('Cannot modify exam structure: active attempts exist.', 423);
        }

        // Set defaults
        $data = $request->all();
        $data['heading_style'] = $data['heading_style'] ?? 'section';
        $data['numbering_style'] = $data['numbering_style'] ?? 'arabic';
        $data['order_index'] = $data['order_index'] ?? $this->getNextOrderIndex($exam->id);

        $group = QuestionGroup::create($data);

        // Create instructions if provided
        if (!empty($data['instructions'])) {
            $group->instructions()->create([
                'content' => $data['instructions'],
                'type' => 'section',
                'order_index' => 0,
                'is_active' => true,
            ]);
        }

        return $this->createdResponse($group->load(['instructions', 'passage']), 'Question group created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show(QuestionGroup $questionGroup): JsonResponse
    {
        return $this->successResponse(
            $questionGroup->load(['questions', 'instructions', 'passage']),
            'Question group retrieved successfully'
        );
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, QuestionGroup $questionGroup): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'nullable|string',
            'description' => 'nullable|string',
            'order_index' => 'nullable|integer',
            'heading_style' => 'nullable|in:' . implode(',', self::VALID_HEADING_STYLES),
            'numbering_style' => 'nullable|in:' . implode(',', self::VALID_NUMBERING_STYLES),
            'passage_id' => 'nullable|exists:passages,id',
            'instructions' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Check if exam has active attempts
        if ($this->hasActiveAttempts($questionGroup->exam_id)) {
            return $this->errorResponse('Cannot modify exam structure: active attempts exist.', 423);
        }

        $data = $request->all();
        unset($data['instructions']); // Handle instructions separately

        $questionGroup->update($data);

        // Update instructions if provided
        if ($request->has('instructions')) {
            $questionGroup->instructions()->delete();
            if (!empty($request->instructions)) {
                $questionGroup->instructions()->create([
                    'content' => $request->instructions,
                    'type' => 'section',
                    'order_index' => 0,
                    'is_active' => true,
                ]);
            }
        }

        return $this->successResponse(
            $questionGroup->load(['instructions', 'passage']),
            'Question group updated successfully'
        );
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(QuestionGroup $questionGroup): JsonResponse
    {
        // Check if exam has active attempts
        if ($this->hasActiveAttempts($questionGroup->exam_id)) {
            return $this->errorResponse('Cannot modify exam structure: active attempts exist.', 423);
        }

        // Unlink questions from this group
        Question::where('group_id', $questionGroup->id)->update(['group_id' => null]);

        $questionGroup->delete();
        return $this->noContentResponse('Question group deleted successfully');
    }

    /**
     * Add questions to a question group.
     */
    public function addQuestions(Request $request, QuestionGroup $questionGroup): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_ids' => 'required|array',
            'question_ids.*' => 'exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Check if exam has active attempts
        if ($this->hasActiveAttempts($questionGroup->exam_id)) {
            return $this->errorResponse('Cannot modify exam structure: active attempts exist.', 423);
        }

        $questionIds = $request->question_ids;

        // Validate that questions belong to the same exam
        $validQuestions = Question::whereIn('id', $questionIds)
            ->where(function ($query) use ($questionGroup) {
                $query->where('exam_id', $questionGroup->exam_id)
                    ->orWhereIn('id', function ($query) use ($questionGroup) {
                        $query->select('question_id')
                            ->from('exam_questions')
                            ->where('exam_id', $questionGroup->exam_id);
                    });
            })
            ->pluck('id')
            ->toArray();

        if (count($validQuestions) !== count($questionIds)) {
            return $this->errorResponse('Some questions do not belong to this exam.', 422);
        }

        // Remove questions from other groups first
        Question::whereIn('id', $questionIds)
            ->where('group_id', '!=', $questionGroup->id)
            ->update(['group_id' => null]);

        // Assign to this group
        Question::whereIn('id', $questionIds)->update(['group_id' => $questionGroup->id]);

        return $this->successResponse(
            $questionGroup->load('questions'),
            'Questions added to group successfully'
        );
    }

    /**
     * Remove a question from a question group.
     */
    public function removeQuestion(QuestionGroup $questionGroup, Question $question): JsonResponse
    {
        // Check if exam has active attempts
        if ($this->hasActiveAttempts($questionGroup->exam_id)) {
            return $this->errorResponse('Cannot modify exam structure: active attempts exist.', 423);
        }

        if ($question->group_id !== $questionGroup->id) {
            return $this->errorResponse('Question does not belong to this group.', 404);
        }

        $question->update(['group_id' => null]);

        return $this->successResponse(null, 'Question removed from group successfully');
    }

    /**
     * Reorder questions within a question group.
     */
    public function reorderQuestions(Request $request, QuestionGroup $questionGroup): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_order' => 'required|array',
            'question_order.*' => 'exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Check if exam has active attempts
        if ($this->hasActiveAttempts($questionGroup->exam_id)) {
            return $this->errorResponse('Cannot modify exam structure: active attempts exist.', 423);
        }

        DB::beginTransaction();
        try {
            foreach ($request->question_order as $index => $questionId) {
                Question::where('id', $questionId)
                    ->where('group_id', $questionGroup->id)
                    ->update(['order_number' => $index + 1]);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->errorResponse('Failed to reorder questions.', 500);
        }

        return $this->successResponse(
            $questionGroup->load('questions'),
            'Questions reordered successfully'
        );
    }

    /**
     * Reorder question groups within an exam.
     */
    public function reorder(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'exam_id' => 'required|exists:exams,id',
            'group_order' => 'required|array',
            'group_order.*' => 'exists:question_groups,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        // Check if exam has active attempts
        if ($this->hasActiveAttempts($request->exam_id)) {
            return $this->errorResponse('Cannot modify exam structure: active attempts exist.', 423);
        }

        DB::beginTransaction();
        try {
            foreach ($request->group_order as $index => $groupId) {
                QuestionGroup::where('id', $groupId)
                    ->where('exam_id', $request->exam_id)
                    ->update(['order_index' => $index]);
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return $this->errorResponse('Failed to reorder groups.', 500);
        }

        $groups = QuestionGroup::where('exam_id', $request->exam_id)
            ->orderBy('order_index')
            ->get();

        return $this->successResponse($groups, 'Question groups reordered successfully');
    }

    /**
     * Check if an exam has active attempts.
     */
    private function hasActiveAttempts(int $examId): bool
    {
        return ExamAttempt::where('exam_id', $examId)
            ->whereIn('attempt_status', ['active', 'in_progress', 'started'])
            ->exists();
    }

    /**
     * Get the next order index for a new question group.
     */
    private function getNextOrderIndex(int $examId): int
    {
        $maxOrder = QuestionGroup::where('exam_id', $examId)->max('order_index');
        return ($maxOrder ?? -1) + 1;
    }
}