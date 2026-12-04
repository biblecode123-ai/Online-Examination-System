<?php

namespace App\Http\Controllers\Api\V1\Question;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Resources\PassageResource;
use App\Http\Resources\QuestionResource;
use App\Models\Passage;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class PassageController extends BaseController
{
    /**
     * Display a listing of passages.
     */
    public function index(): JsonResponse
    {
        $passages = Passage::select('id', 'title', 'content', 'created_at', 'updated_at')
            ->withCount('questions')
            ->orderBy('created_at', 'desc')
            ->paginate(15); // eager:ok
            
        return $this->paginatedResponse($passages, 'Passages retrieved successfully');
    }

    /**
     * Get all passages (simple list for dropdowns).
     */
    public function listAll(): JsonResponse
    {
        $passages = Passage::select('id', 'title', 'content')
            ->withCount('questions')
            ->orderBy('title', 'asc')
            ->get();
        return $this->successResponse($passages, 'Passages retrieved successfully');
    }

    /**
     * Store a newly created passage.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'nullable|string|max:255',
            'content' => 'required|string',
            'question_ids' => 'nullable|array',
            'question_ids.*' => 'exists:questions,id',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        try {
            $result = DB::transaction(function () use ($request) {
                $passage = Passage::create([
                    'title' => $request->title,
                    'content' => $request->content,
                ]);

                if ($request->has('question_ids')) {
                    Question::whereIn('id', $request->question_ids)->update(['passage_id' => $passage->id]);
                }

                return new PassageResource($passage->load('questions'));
            });

            return $this->createdResponse($result, 'Passage created successfully');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to create passage', $e);
        }
    }

    /**
     * Display the specified passage with its questions.
     */
    public function show($id): JsonResponse
    {
        try {
            $passage = Passage::with(['questions.options', 'questions.topic'])->findOrFail($id);
            return $this->successResponse(new PassageResource($passage), 'Passage retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Passage not found');
        }
    }

    /**
     * Update the specified passage.
     */
    public function update(Request $request, $id): JsonResponse
    {
        try {
            $passage = Passage::findOrFail($id);
        } catch (\Exception $e) {
            return $this->notFoundResponse('Passage not found');
        }
        
        $validator = Validator::make($request->all(), [
            'title' => 'nullable|string|max:255',
            'content' => 'required|string',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $passage->update($request->only(['title', 'content']));
        
        return $this->successResponse(new PassageResource($passage), 'Passage updated successfully');
    }

    /**
     * Remove the specified passage.
     */
    public function destroy($id): JsonResponse
    {
        try {
            $passage = Passage::findOrFail($id);
            $passage->delete();
            return $this->noContentResponse('Passage deleted successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Passage not found');
        }
    }

    /**
     * Get only questions for a specific passage.
     */
    public function getQuestions($id): JsonResponse
    {
        try {
            $passage = Passage::findOrFail($id);
            $questions = $passage->questions()->with(['options', 'topic'])->get();
            return $this->successResponse(QuestionResource::collection($questions), 'Passage questions retrieved successfully');
        } catch (\Exception $e) {
            return $this->notFoundResponse('Passage not found');
        }
    }
}