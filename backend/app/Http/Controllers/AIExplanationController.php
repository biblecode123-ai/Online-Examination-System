<?php

namespace App\Http\Controllers;

use App\Models\Question;
use App\Services\AIExplanationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Log;

class AIExplanationController extends Controller
{
    protected AIExplanationService $aiExplanationService;

    public function __construct(AIExplanationService $aiExplanationService)
    {
        $this->aiExplanationService = $aiExplanationService;
    }

    /**
     * Explain a question using AI.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function explainQuestion(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'student_answer' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors()
            ], 422);
        }

        try {
            $question = Question::findOrFail($request->question_id);
            $studentAnswer = $request->student_answer;

            $aiExplanation = $this->aiExplanationService->getExplanation($question, $studentAnswer);

            if ($aiExplanation) {
                return response()->json([
                    'success' => true,
                    'ai_explanation' => $aiExplanation
                ]);
            }

            return response()->json([
                'success' => false,
                'message' => 'AI explanation is temporarily unavailable.'
            ], 500);

        } catch (\Exception $e) {
            Log::error('AIExplanationController Error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'AI explanation is temporarily unavailable.'
            ], 500);
        }
    }
}
