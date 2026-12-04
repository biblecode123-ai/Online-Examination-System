<?php

namespace App\Http\Controllers\Api\V1\Student;

use App\Http\Controllers\Api\V1\BaseController;
use App\Services\StudentPerformanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class StudentPerformanceController extends BaseController
{
    private StudentPerformanceService $performanceService;

    public function __construct(StudentPerformanceService $performanceService)
    {
        $this->performanceService = $performanceService;
    }

    public function getMyPerformance(): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        try {
            $data = $this->performanceService->getPerformance($user->id);

            return $this->successResponse($data);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch performance: ' . $e->getMessage(), $e);
        }
    }

    public function getStudentPerformance(int $studentId): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        if (!$user->hasRole('admin') && !$user->hasRole('teacher')) {
            return $this->forbiddenResponse('Admin or teacher access required');
        }

        try {
            $data = $this->performanceService->getPerformance($studentId);

            return $this->successResponse($data);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch student performance: ' . $e->getMessage(), $e);
        }
    }

    public function getMyChallengeQuestions(string $mode = 'weak_topics'): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        if (!in_array($mode, ['global', 'weak_topics', 'mixed'])) {
            $mode = 'weak_topics';
        }

        try {
            $challengeQuestions = $this->performanceService->getChallengeQuestions($user->id, $mode);

            return $this->successResponse([
                'mode' => $mode,
                'challenge_questions' => $challengeQuestions,
                'total_questions' => count($challengeQuestions),
            ]);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch challenge questions: ' . $e->getMessage(), $e);
        }
    }

    public function searchMyTopicPerformance(): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        $searchTerm = request('q', '');

        if (strlen($searchTerm) < 2) {
            return $this->errorResponse('Search term must be at least 2 characters', 400);
        }

        try {
            $results = $this->performanceService->searchTopicPerformance($user->id, $searchTerm);

            return $this->successResponse([
                'search_term' => $searchTerm,
                'results' => $results,
            ]);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to search topics: ' . $e->getMessage(), $e);
        }
    }

    public function getQuestionTypeAnalysis(): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        try {
            $data = $this->performanceService->getPerformance($user->id);

            return $this->successResponse($data['question_type_analysis']);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch question type analysis: ' . $e->getMessage(), $e);
        }
    }

    /**
     * GET /api/v1/performance/study-analytics
     */
    public function getStudyAnalytics(): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        $period = request('period', '30d');

        try {
            $service = new \App\Services\StudentStudyAnalyticsService();
            $data = $service->getAnalytics($user->id, $period);

            return $this->successResponse($data);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch study analytics: ' . $e->getMessage(), $e);
        }
    }

    /**
     * GET /api/v1/student/real-exam/overview
     * Get Real Exam performance overview statistics
     */
    public function getRealExamOverview(): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        try {
            $data = $this->performanceService->getRealExamOverview($user->id);

            return $this->successResponse($data);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch Real Exam overview: ' . $e->getMessage(), $e);
        }
    }

    /**
     * GET /api/v1/student/real-exam/history
     * Get paginated Real Exam attempt history
     */
    public function getRealExamHistory(): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        try {
            $page = request('page', 1);
            $perPage = request('per_page', 15);
            $status = request('status'); // Filter by status: completed, submitted, expired, active
            $search = request('search'); // Search by exam title

            $data = $this->performanceService->getRealExamHistory($user->id, $page, $perPage, $status, $search);

            return $this->successResponse($data);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch Real Exam history: ' . $e->getMessage(), $e);
        }
    }

    /**
     * GET /api/v1/student/real-exam/{attemptId}
     * Get detailed Real Exam result for a specific attempt
     */
    public function getRealExamResult(int $attemptId): JsonResponse
    {
        $user = Auth::user();

        if (!$user) {
            return $this->unauthorizedResponse();
        }

        try {
            $data = $this->performanceService->getRealExamResult($user->id, $attemptId);

            if (!$data) {
                return $this->errorResponse('Attempt not found or not authorized', 404);
            }

            return $this->successResponse($data);
        } catch (\Exception $e) {
            return $this->serverErrorResponse('Failed to fetch Real Exam result: ' . $e->getMessage(), $e);
        }
    }
}
