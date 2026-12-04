<?php

namespace App\Http\Controllers\Api\V1\Question;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\QuestionStatisticsService;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentQuestionStatsController extends BaseController
{
    public function __construct(
        protected QuestionStatisticsService $statsService
    ) {}

    /**
     * GET /api/v1/student/questions/{questionId}/stats
     * Returns student-friendly stats for a question.
     */
    public function getQuestionStats(Request $request, int $questionId): JsonResponse
    {
        $user = $request->user();

        if (!$question = Question::find($questionId)) {
            return $this->notFoundResponse('Question not found');
        }

        $stats = $this->statsService->getStudentStats($questionId, $user->id);

        if (!$stats) {
            return $this->successResponse([
                'difficulty' => 'unknown',
                'difficulty_score' => 0,
                'success_rate' => 0,
                'average_time' => 0,
                'confidence' => 'low',
                'your_attempts' => 0,
                'your_best_time' => null,
                'your_last_result' => null,
                'bookmarked' => false,
            ], 'No statistics available yet');
        }

        return $this->successResponse($stats, 'Question stats retrieved');
    }

    /**
     * POST /api/v1/student/questions/{questionId}/hint
     * Track hint usage.
     */
    public function trackHint(Request $request, int $questionId): JsonResponse
    {
        $examId = $request->input('exam_id');
        if (!$examId) {
            return $this->errorResponse('exam_id is required', 422);
        }

        $this->statsService->trackHintUsage($questionId, $examId);
        return $this->successResponse(null, 'Hint usage tracked');
    }

    /**
     * POST /api/v1/student/questions/{questionId}/ai-explanation
     * Track AI explanation usage.
     */
    public function trackAiExplanation(Request $request, int $questionId): JsonResponse
    {
        $examId = $request->input('exam_id');
        if (!$examId) {
            return $this->errorResponse('exam_id is required', 422);
        }

        $this->statsService->trackAiExplanation($questionId, $examId);
        return $this->successResponse(null, 'AI explanation tracked');
    }

    /**
     * POST /api/v1/student/questions/{questionId}/bookmark
     * Track bookmark.
     */
    public function trackBookmark(Request $request, int $questionId): JsonResponse
    {
        $examId = $request->input('exam_id');
        if (!$examId) {
            return $this->errorResponse('exam_id is required', 422);
        }

        $this->statsService->trackBookmark($questionId, $examId);
        return $this->successResponse(null, 'Bookmark tracked');
    }

    /**
     * POST /api/v1/student/questions/{questionId}/report
     * Track report.
     */
    public function trackReport(Request $request, int $questionId): JsonResponse
    {
        $examId = $request->input('exam_id');
        if (!$examId) {
            return $this->errorResponse('exam_id is required', 422);
        }

        $this->statsService->trackReport($questionId, $examId);
        return $this->successResponse(null, 'Report tracked');
    }
}
