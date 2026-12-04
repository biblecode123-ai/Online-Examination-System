<?php

namespace App\Http\Controllers\Api\V1\Question;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\QuestionOptionResource;
use App\Models\QuestionOption;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class QuestionOptionController extends BaseController
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
        $options = QuestionOption::with(['question'])->paginate($perPage);
        return $this->paginatedResponse($options, 'Options retrieved successfully');
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'option_text' => 'required|string',
            'is_correct' => 'required|boolean',
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $option = QuestionOption::create($request->all());
        return $this->createdResponse(new QuestionOptionResource($option), 'Option created successfully');
    }

    /**
     * Display the specified resource.
     */
    public function show($id): JsonResponse
    {
        try {
            $option = QuestionOption::with(['question'])->findOrFail($id);
            return $this->successResponse(new QuestionOptionResource($option), 'Option retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Option not found');
        }
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'option_text' => 'sometimes|required|string',
            'is_correct' => 'sometimes|required|boolean',
            'question_id' => 'sometimes|required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $option = QuestionOption::findOrFail($id);
            $option->update($request->all());
            return $this->successResponse(new QuestionOptionResource($option), 'Option updated successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Option not found');
        }
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id): JsonResponse
    {
        try {
            $option = QuestionOption::findOrFail($id);
            $option->delete();
            return $this->noContentResponse('Option deleted successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Option not found');
        }
    }

    /**
     * Get options for a specific question.
     */
    public function getByQuestion($questionId): JsonResponse
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $options = QuestionOption::where('question_id', $questionId)
            ->with(['question'])
            ->orderBy('id', 'asc')
            ->get();

        return $this->successResponse(QuestionOptionResource::collection($options), 'Options retrieved successfully');
    }

    /**
     * Get correct options for a specific question.
     */
    public function getCorrectOptions($questionId): JsonResponse
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $options = QuestionOption::where('question_id', $questionId)
            ->where('is_correct', true)
            ->with(['question'])
            ->orderBy('id', 'asc')
            ->get();

        return $this->successResponse(QuestionOptionResource::collection($options), 'Correct options retrieved successfully');
    }

    /**
     * Get incorrect options for a specific question.
     */
    public function getIncorrectOptions($questionId): JsonResponse
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $options = QuestionOption::where('question_id', $questionId)
            ->where('is_correct', false)
            ->with(['question'])
            ->orderBy('id', 'asc')
            ->get();

        return $this->successResponse(QuestionOptionResource::collection($options), 'Incorrect options retrieved successfully');
    }

    /**
     * Get options for exam (without correct answers).
     */
    public function getForExam($questionId): JsonResponse
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $options = QuestionOption::where('question_id', $questionId)
            ->with(['question:id,question_text,question_type'])
            ->orderBy('id', 'asc')
            ->get();

        $optionsForExam = $options->map(function ($option) {
            return [
                'id' => $option->id,
                'option_text' => $option->option_text,
                'option_image' => $option->option_image,
                'question' => $option->question,
            ];
        });

        return $this->successResponse($optionsForExam, 'Exam options retrieved successfully');
    }

    /**
     * Search options by text.
     */
    public function search(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
        $options = QuestionOption::where('option_text', 'like', '%' . $request->query . '%')
            ->with(['question'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return $this->paginatedResponse($options, 'Search results retrieved successfully');
    }

    /**
     * Get option statistics.
     */
    public function getStatistics(): JsonResponse
    {
        $totalOptions = QuestionOption::count();
        $correctOptions = QuestionOption::where('is_correct', true)->count();
        $incorrectOptions = QuestionOption::where('is_correct', false)->count();
        
        $optionsByQuestion = QuestionOption::select('question_id')
            ->selectRaw('COUNT(*) as count')
            ->with(['question:id,question_text'])
            ->groupBy('question_id')
            ->get();

        $questionsWithoutOptions = \App\Models\Question::whereDoesntHave('questionOptions')->count();

        return $this->successResponse([
            'total_options' => $totalOptions,
            'correct_options' => $correctOptions,
            'incorrect_options' => $incorrectOptions,
            'correct_rate' => $totalOptions > 0 ? round(($correctOptions / $totalOptions) * 100, 2) : 0,
            'options_by_question' => $optionsByQuestion,
            'questions_without_options' => $questionsWithoutOptions,
            'average_options_per_question' => $totalOptions > 0 ? round($totalOptions / max(1, \App\Models\Question::count() - $questionsWithoutOptions), 2) : 0,
        ], 'Statistics retrieved successfully');
    }

    /**
     * Validate question options.
     */
    public function validateQuestionOptions($questionId): JsonResponse
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $question = \App\Models\Question::findOrFail($questionId);
        $options = QuestionOption::where('question_id', $questionId)->get();
        
        $validation = [
            'question_id' => $questionId,
            'question_type' => $question->question_type,
            'total_options' => $options->count(),
            'correct_options' => $options->where('is_correct', true)->count(),
            'is_valid' => true,
            'errors' => [],
            'warnings' => [],
        ];

        switch ($question->question_type) {
            case 'multiple_choice':
                if ($options->count() < 2) {
                    $validation['is_valid'] = false;
                    $validation['errors'][] = 'Multiple choice questions must have at least 2 options';
                }
                
                if ($options->where('is_correct', true)->count() !== 1) {
                    $validation['is_valid'] = false;
                    $validation['errors'][] = 'Multiple choice questions must have exactly 1 correct option';
                }
                break;

            case 'true_false':
                if ($options->count() !== 2) {
                    $validation['is_valid'] = false;
                    $validation['errors'][] = 'True/False questions must have exactly 2 options';
                }
                
                if ($options->where('is_correct', true)->count() !== 1) {
                    $validation['is_valid'] = false;
                    $validation['errors'][] = 'True/False questions must have exactly 1 correct option';
                }
                break;

            case 'essay':
                if ($options->count() > 0) {
                    $validation['warnings'][] = 'Essay questions typically do not have options';
                }
                break;
        }

        $emptyOptions = $options->filter(function ($option) {
            return empty(trim($option->option_text));
        });

        if ($emptyOptions->count() > 0) {
            $validation['is_valid'] = false;
            $validation['errors'][] = 'Some options have empty text';
        }

        return $this->successResponse($validation, 'Validation completed');
    }

    /**
     * Bulk create options for a question.
     */
    public function bulkCreate(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'options' => 'required|array|min:1',
            'options.*.option_text' => 'required|string',
            'options.*.is_correct' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $createdOptions = [];
        foreach ($request->options as $optionData) {
            $option = QuestionOption::create([
                'question_id' => $request->question_id,
                'option_text' => $optionData['option_text'],
                'is_correct' => $optionData['is_correct'],
                'option_image' => $optionData['option_image'] ?? null,
            ]);
            $createdOptions[] = new QuestionOptionResource($option);
        }

        return $this->createdResponse([
            'options' => $createdOptions,
            'total_created' => count($createdOptions),
        ], 'Options created successfully');
    }

    /**
     * Bulk delete options for a question.
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'option_ids' => 'required|array|min:1',
            'option_ids.*' => 'required|exists:question_options,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $deletedCount = QuestionOption::whereIn('id', $request->option_ids)->delete();

        return $this->successResponse([
            'deleted_count' => $deletedCount,
        ], 'Options deleted successfully');
    }

    /**
     * Set correct option for a question.
     */
    public function setCorrectOption(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'option_id' => 'required|exists:question_options,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $option = QuestionOption::where('question_id', $request->question_id)
                ->where('id', $request->option_id)
                ->firstOrFail();

            QuestionOption::where('question_id', $request->question_id)
                ->update(['is_correct' => false]);

            $option->update(['is_correct' => true]);

            return $this->successResponse(new QuestionOptionResource($option), 'Correct option set successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Option not found');
        }
    }

    /**
     * Get options with images.
     */
    public function getWithImages(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 50), 1), 200);
        $options = QuestionOption::whereNotNull('option_image')
            ->where('option_image', '!=', '')
            ->with(['question'])
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);

        return $this->paginatedResponse($options, 'Options with images retrieved successfully');
    }
}