<?php

namespace App\Http\Controllers;

use App\Models\QuestionFeedback;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class QuestionFeedbackController extends Controller
{
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'exam_attempt_id' => 'nullable|exists:exam_attempts,id',
            'feedback_type' => 'required|in:wrong_answer,unclear,typo,difficult,easy,other',
            'comment' => 'nullable|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $feedback = QuestionFeedback::create([
            'user_id' => $request->user()->id,
            'question_id' => $request->question_id,
            'exam_attempt_id' => $request->exam_attempt_id,
            'feedback_type' => $request->feedback_type,
            'comment' => $request->comment,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Feedback submitted',
            'data' => $feedback,
        ]);
    }

    public function myFeedback(Request $request)
    {
        $feedback = QuestionFeedback::with(['question:id,question_text'])
            ->where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return response()->json([
            'success' => true,
            'data' => $feedback->items(),
            'pagination' => [
                'current_page' => $feedback->currentPage(),
                'per_page' => $feedback->perPage(),
                'total' => $feedback->total(),
                'total_pages' => $feedback->lastPage(),
            ],
        ]);
    }
}
