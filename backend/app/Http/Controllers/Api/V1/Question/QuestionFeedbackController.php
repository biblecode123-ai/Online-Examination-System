<?php

namespace App\Http\Controllers\Api\V1\Question;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\QuestionFeedback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class QuestionFeedbackController extends BaseController
{
    /**
     * Store a new feedback.
     */
    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'exam_attempt_id' => 'nullable|exists:exam_attempts,id',
            'feedback_type' => 'required|in:wrong_answer,unclear,typo,difficult,easy,other',
            'comment' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors()->toArray());
        }

        $feedback = QuestionFeedback::create([
            'user_id' => $request->user()->id,
            'question_id' => $request->question_id,
            'exam_attempt_id' => $request->exam_attempt_id,
            'feedback_type' => $request->feedback_type,
            'comment' => $request->comment,
        ]);

        return $this->createdResponse($feedback, 'Feedback submitted');
    }

    /**
     * Get current user's feedback.
     */
    public function myFeedback(Request $request): JsonResponse
    {
        $feedback = QuestionFeedback::with(['question:id,question_text'])
            ->where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return $this->paginatedResponse($feedback, 'Feedback retrieved successfully');
    }
}