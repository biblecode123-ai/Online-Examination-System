<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AdaptiveLearningService;
use App\Models\StudyQuiz;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdaptiveLearningController extends Controller
{
    protected AdaptiveLearningService $adaptiveService;

    public function __construct(AdaptiveLearningService $adaptiveService)
    {
        $this->adaptiveService = $adaptiveService;
    }

    /**
     * Process a failed quiz and start adaptive learning.
     * POST /api/study-adaptive/process-quiz/{quizId}
     */
    public function processQuiz(Request $request, int $quizId): JsonResponse
    {
        try {
            $quiz = StudyQuiz::findOrFail($quizId);

            if ($quiz->student_id !== $request->user()->id) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }

            if ($quiz->status !== 'completed') {
                return response()->json(['message' => 'Quiz must be completed first'], 400);
            }

            $result = $this->adaptiveService->processFailedQuiz($quiz);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to process quiz: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Start adaptive learning for a specific question.
     * POST /api/study-adaptive/start/{questionId}
     */
    public function startSession(Request $request, int $questionId): JsonResponse
    {
        try {
            $taskId = $request->input('task_id');
            $result = $this->adaptiveService->startAdaptiveSession(
                $request->user()->id,
                $questionId,
                $taskId
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to start adaptive session: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Submit retry answers for an adaptive learning session.
     * POST /api/study-adaptive/retry/{sessionId}
     */
    public function submitRetry(Request $request, int $sessionId): JsonResponse
    {
        try {
            $session = \App\Models\AdaptiveLearningSession::findOrFail($sessionId);

            if ($session->student_id !== $request->user()->id) {
                return response()->json(['message' => 'Unauthorized'], 403);
            }

            $answers = $request->input('answers', []);
            $result = $this->adaptiveService->submitRetryAnswers($sessionId, $answers);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to submit retry: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get adaptive learning sessions for the student.
     * GET /api/study-adaptive/sessions
     */
    public function sessions(Request $request): JsonResponse
    {
        try {
            $taskId = $request->query('task_id');
            $result = $this->adaptiveService->getStudentSessions(
                $request->user()->id,
                $taskId
            );

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch sessions: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get adaptive learning summary.
     * GET /api/study-adaptive/summary
     */
    public function summary(Request $request): JsonResponse
    {
        try {
            $result = $this->adaptiveService->getSummary($request->user()->id);

            return response()->json([
                'success' => true,
                'data' => $result,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch summary: ' . $e->getMessage()], 500);
        }
    }
}
