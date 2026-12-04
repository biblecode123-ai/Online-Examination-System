<?php

namespace App\Http\Controllers\Api\V1\AI;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Question;
use App\Services\AIExplanationForbiddenException;
use App\Services\AIExplanationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class AIExplanationController extends BaseController
{
    protected AIExplanationService $aiExplanationService;

    public function __construct(AIExplanationService $aiExplanationService)
    {
        $this->aiExplanationService = $aiExplanationService;
    }

    public function explainQuestion(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'question_id' => 'required|exists:questions,id',
            'student_answer' => 'required|string|max:1000',
        ]);

        if ($validator->fails()) {
            return $this->validationErrorResponse($validator->errors());
        }

        try {
            $question = Question::findOrFail($request->question_id);
            $studentAnswer = $request->student_answer;

            try {
                $aiExplanation = $this->aiExplanationService
                    ->setUserContext($request->user()?->id)
                    ->getExplanation($question, $studentAnswer);
            } catch (AIExplanationForbiddenException $e) {
                // Active timed attempt in progress — no AI teaching content.
                return $this->forbiddenResponse($e->getMessage());
            }

            if ($aiExplanation) {
                return $this->successResponse(['ai_explanation' => $aiExplanation]);
            }

            return $this->serverErrorResponse('AI explanation is temporarily unavailable.');
        } catch (\Exception $e) {
            return $this->serverErrorResponse('AI explanation is temporarily unavailable.', $e);
        }
    }
}
