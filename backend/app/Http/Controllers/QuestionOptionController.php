<?php

namespace App\Http\Controllers;

use App\Http\Resources\QuestionOptionResource;
use App\Models\QuestionOption;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class QuestionOptionController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        $options = QuestionOption::with(['question'])->get();
        return QuestionOptionResource::collection($options);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'option_text' => 'required|string',
            'is_correct' => 'required|boolean',
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $option = QuestionOption::create($request->all());
        return new QuestionOptionResource($option);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $option = QuestionOption::with(['question'])->findOrFail($id);
        return new QuestionOptionResource($option);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'option_text' => 'sometimes|required|string',
            'is_correct' => 'sometimes|required|boolean',
            'question_id' => 'sometimes|required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $option = QuestionOption::findOrFail($id);
        $option->update($request->all());
        
        return new QuestionOptionResource($option);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $option = QuestionOption::findOrFail($id);
        $option->delete();

        return response()->json(['message' => 'Question option deleted successfully']);
    }

    /**
     * Get options for a specific question.
     *
     * @param  int  $questionId
     * @return \Illuminate\Http\Response
     */
    public function getByQuestion($questionId)
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $options = QuestionOption::where('question_id', $questionId)
            ->with(['question'])
            ->orderBy('id', 'asc')
            ->get();

        return QuestionOptionResource::collection($options);
    }

    /**
     * Get correct options for a specific question.
     *
     * @param  int  $questionId
     * @return \Illuminate\Http\Response
     */
    public function getCorrectOptions($questionId)
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $options = QuestionOption::where('question_id', $questionId)
            ->where('is_correct', true)
            ->with(['question'])
            ->orderBy('id', 'asc')
            ->get();

        return QuestionOptionResource::collection($options);
    }

    /**
     * Get incorrect options for a specific question.
     *
     * @param  int  $questionId
     * @return \Illuminate\Http\Response
     */
    public function getIncorrectOptions($questionId)
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $options = QuestionOption::where('question_id', $questionId)
            ->where('is_correct', false)
            ->with(['question'])
            ->orderBy('id', 'asc')
            ->get();

        return QuestionOptionResource::collection($options);
    }

    /**
     * Get options for exam (without correct answers).
     *
     * @param  int  $questionId
     * @return \Illuminate\Http\Response
     */
    public function getForExam($questionId)
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $options = QuestionOption::where('question_id', $questionId)
            ->with(['question:id,question_text,question_type'])
            ->orderBy('id', 'asc')
            ->get();

        // Remove is_correct field for exam security
        $optionsForExam = $options->map(function ($option) {
            return [
                'id' => $option->id,
                'option_text' => $option->option_text,
                'option_image' => $option->option_image,
                'question' => $option->question,
            ];
        });

        return response()->json($optionsForExam);
    }

    /**
     * Search options by text.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function search(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'query' => 'required|string|min:2',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $options = QuestionOption::where('option_text', 'like', '%' . $request->query . '%')
            ->with(['question'])
            ->orderBy('created_at', 'desc')
            ->get();

        return QuestionOptionResource::collection($options);
    }

    /**
     * Get option statistics.
     *
     * @return \Illuminate\Http\Response
     */
    public function getStatistics()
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

        return response()->json([
            'total_options' => $totalOptions,
            'correct_options' => $correctOptions,
            'incorrect_options' => $incorrectOptions,
            'correct_rate' => $totalOptions > 0 ? round(($correctOptions / $totalOptions) * 100, 2) : 0,
            'options_by_question' => $optionsByQuestion,
            'questions_without_options' => $questionsWithoutOptions,
            'average_options_per_question' => $totalOptions > 0 ? round($totalOptions / max(1, \App\Models\Question::count() - $questionsWithoutOptions), 2) : 0,
        ]);
    }

    /**
     * Validate question options.
     *
     * @param  int  $questionId
     * @return \Illuminate\Http\Response
     */
    public function validateQuestionOptions($questionId)
    {
        $validator = Validator::make(['question_id' => $questionId], [
            'question_id' => 'required|exists:questions,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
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

        // Validation rules based on question type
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

        // Check for empty option texts
        $emptyOptions = $options->filter(function ($option) {
            return empty(trim($option->option_text));
        });

        if ($emptyOptions->count() > 0) {
            $validation['is_valid'] = false;
            $validation['errors'][] = 'Some options have empty text';
        }

        return response()->json($validation);
    }

    /**
     * Bulk create options for a question.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function bulkCreate(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'options' => 'required|array|min:1',
            'options.*.option_text' => 'required|string',
            'options.*.is_correct' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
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

        return response()->json([
            'message' => 'Options created successfully',
            'options' => $createdOptions,
            'total_created' => count($createdOptions),
        ]);
    }

    /**
     * Bulk delete options for a question.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function bulkDelete(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'option_ids' => 'required|array|min:1',
            'option_ids.*' => 'required|exists:question_options,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $deletedCount = QuestionOption::whereIn('id', $request->option_ids)->delete();

        return response()->json([
            'message' => 'Options deleted successfully',
            'deleted_count' => $deletedCount,
        ]);
    }

    /**
     * Set correct option for a question.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function setCorrectOption(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'option_id' => 'required|exists:question_options,id',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Verify option belongs to the question
        $option = QuestionOption::where('question_id', $request->question_id)
            ->where('id', $request->option_id)
            ->firstOrFail();

        // Set all options to incorrect, then set the specified one to correct
        QuestionOption::where('question_id', $request->question_id)
            ->update(['is_correct' => false]);

        $option->update(['is_correct' => true]);

        return new QuestionOptionResource($option);
    }

    /**
     * Get options with images.
     *
     * @return \Illuminate\Http\Response
     */
    public function getWithImages()
    {
        $options = QuestionOption::whereNotNull('option_image')
            ->where('option_image', '!=', '')
            ->with(['question'])
            ->orderBy('created_at', 'desc')
            ->get();

        return QuestionOptionResource::collection($options);
    }
}
