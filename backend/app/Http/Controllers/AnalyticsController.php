<?php

namespace App\Http\Controllers;

use App\Services\AnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AnalyticsController extends Controller
{
    private AnalyticsService $analyticsService;

    public function __construct(AnalyticsService $analyticsService)
    {
        $this->analyticsService = $analyticsService;
    }

    private function checkAdmin(): ?JsonResponse
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('admin')) {
            return response()->json([
                'success' => false,
                'message' => 'Admin access required',
            ], 403);
        }
        return null;
    }

    public function getDashboard(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $data = $this->analyticsService->getDashboard();

            return response()->json([
                'success' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            // CRITICAL: Log error but return 200 OK with safe fallback
            // NEVER return 500 in production analytics
            \Log::error('AnalyticsController::getDashboard - CRITICAL ERROR: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return response()->json([
                'success' => true,
                'data' => [
                    'overview' => [
                        'total_exams' => 0,
                        'total_questions' => 0,
                        'total_attempts' => 0,
                        'total_students' => 0,
                        'total_categories' => 0,
                    ],
                    'exams' => ['active' => 0, 'inactive' => 0, 'total' => 0],
                    'questions' => ['approved' => 0, 'pending' => 0, 'total' => 0],
                    'users' => ['students' => 0, 'teachers' => 0, 'admins' => 0, 'total' => 0],
                ],
                'message' => 'Dashboard analytics retrieved with fallback values',
                'warning' => 'Some analytics could not be calculated'
            ], 200);
        }
    }

    public function getExamAnalytics(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $data = $this->analyticsService->getExamAnalytics();
            $data['score_distribution'] = $this->analyticsService->getScoreDistribution();

            return response()->json([
                'success' => true,
                'data' => $data,
                'insights' => $this->generateExamInsights($data),
            ], 200);
        } catch (\Exception $e) {
            \Log::error('AnalyticsController::getExamAnalytics - CRITICAL ERROR: ' . $e->getMessage());
            
            return response()->json([
                'success' => true,
                'data' => [
                    'categories' => [],
                    'exams' => [],
                    'daily' => [],
                ],
                'insights' => [],
                'message' => 'Exam analytics retrieved with fallback values',
                'warning' => 'Some analytics could not be calculated'
            ], 200);
        }
    }

    public function getQuestionAnalytics(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $data = $this->analyticsService->getQuestionAnalytics();

            return response()->json([
                'success' => true,
                'data' => $data,
                'insights' => $this->generateQuestionInsights($data),
            ], 200);
        } catch (\Exception $e) {
            \Log::error('AnalyticsController::getQuestionAnalytics - CRITICAL ERROR: ' . $e->getMessage());
            
            return response()->json([
                'success' => true,
                'data' => [
                    'summary' => ['total' => 0, 'approved' => 0, 'pending' => 0],
                    'performance' => [],
                    'failed_questions' => [],
                    'easy_questions' => [],
                ],
                'insights' => [],
                'message' => 'Question analytics retrieved with fallback values',
                'warning' => 'Some analytics could not be calculated'
            ], 200);
        }
    }

    public function getTopicAnalytics(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $data = $this->analyticsService->getTopicAnalytics();

            return response()->json([
                'success' => true,
                'data' => $data,
                'insights' => $this->generateTopicInsights($data),
            ], 200);
        } catch (\Exception $e) {
            \Log::error('AnalyticsController::getTopicAnalytics - CRITICAL ERROR: ' . $e->getMessage());
            
            return response()->json([
                'success' => true,
                'data' => [
                    'topics' => [],
                    'weak_topics' => [],
                    'strong_topics' => [],
                ],
                'insights' => [],
                'message' => 'Topic analytics retrieved with fallback values',
                'warning' => 'Some analytics could not be calculated'
            ], 200);
        }
    }

    public function getContentAnalytics(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $data = $this->analyticsService->getContentAnalytics();

            return response()->json([
                'success' => true,
                'data' => $data,
            ], 200);
        } catch (\Exception $e) {
            \Log::error('AnalyticsController::getContentAnalytics - CRITICAL ERROR: ' . $e->getMessage());
            
            return response()->json([
                'success' => true,
                'data' => [
                    'total_questions' => 0,
                    'questions_per_exam' => [],
                ],
                'message' => 'Content analytics retrieved with fallback values',
                'warning' => 'Some analytics could not be calculated'
            ], 200);
        }
    }

    public function getUserAnalytics(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $data = $this->analyticsService->getUserAnalytics();

            return response()->json([
                'success' => true,
                'data' => $data,
                'insights' => $this->generateUserInsights($data),
            ], 200);
        } catch (\Exception $e) {
            \Log::error('AnalyticsController::getUserAnalytics - CRITICAL ERROR: ' . $e->getMessage());
            
            return response()->json([
                'success' => true,
                'data' => [
                    'total_students' => 0,
                    'premium_users' => 0,
                    'free_users' => 0,
                    'premium_percentage' => 0,
                    'active_users' => 0,
                    'active_subscribers' => 0,
                ],
                'insights' => [],
                'message' => 'User analytics retrieved with fallback values',
                'warning' => 'Some analytics could not be calculated'
            ], 200);
        }
    }

    public function getRevenueAnalytics(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $data = $this->analyticsService->getRevenueAnalytics();

            return response()->json([
                'success' => true,
                'data' => $data,
                'insights' => $this->generateRevenueInsights($data),
            ], 200);
        } catch (\Exception $e) {
            \Log::error('AnalyticsController::getRevenueAnalytics - CRITICAL ERROR: ' . $e->getMessage());
            
            return response()->json([
                'success' => true,
                'data' => [
                    'total_revenue' => 0,
                    'pending_payments' => 0,
                    'revenue_per_day' => [],
                    'revenue_per_plan' => [],
                ],
                'insights' => [],
                'message' => 'Revenue analytics retrieved with fallback values',
                'warning' => 'Some analytics could not be calculated'
            ], 200);
        }
    }

    private function generateExamInsights(array $data): array
    {
        $insights = [];

        if (!empty($data['categories'])) {
            $topCategory = $data['categories'][0] ?? null;
            if ($topCategory && $topCategory['total_attempts'] > 0) {
                $insights[] = "{$topCategory['name']} is the most popular category with {$topCategory['total_attempts']} attempts.";
            }
        }

        if (!empty($data['exams'])) {
            $topExam = $data['exams'][0] ?? null;
            if ($topExam && $topExam['total_attempts'] > 0) {
                $insights[] = "{$topExam['title']} is the most attempted exam with {$topExam['total_attempts']} attempts.";
            }
        }

        return $insights;
    }

    private function generateQuestionInsights(array $data): array
    {
        $insights = [];

        if (!empty($data['failed_questions'])) {
            $mostFailed = $data['failed_questions'][0] ?? null;
            if ($mostFailed && $mostFailed['failure_rate'] > 50) {
                $insights[] = "Question about '{$mostFailed['topic']}' has high failure rate ({$mostFailed['failure_rate']}%). Consider adding explanations.";
            }
        }

        if (!empty($data['easy_questions'])) {
            $mostEasy = $data['easy_questions'][0] ?? null;
            if ($mostEasy && $mostEasy['success_rate'] > 90) {
                $insights[] = "Questions about '{$mostEasy['topic']}' have high success rate ({$mostEasy['success_rate']}%). Good for building confidence.";
            }
        }

        return $insights;
    }

    private function generateTopicInsights(array $data): array
    {
        $insights = [];

        if (!empty($data['weak_topics'])) {
            $weakTopic = $data['weak_topics'][0] ?? null;
            if ($weakTopic && $weakTopic['failure_rate'] > 40) {
                $insights[] = "Topic '{$weakTopic['name']}' needs attention with {$weakTopic['failure_rate']}% failure rate. Add more practice questions.";
            }
        }

        if (!empty($data['strong_topics'])) {
            $strongTopic = $data['strong_topics'][0] ?? null;
            if ($strongTopic && $strongTopic['success_rate'] > 80) {
                $insights[] = "Topic '{$strongTopic['name']}' shows strong performance ({$strongTopic['success_rate']}% success). Great for student confidence.";
            }
        }

        return $insights;
    }

    private function generateUserInsights(array $data): array
    {
        $insights = [];

        $premiumPercentage = $data['premium_percentage'] ?? 0;
        if ($premiumPercentage < 10) {
            $insights[] = "Low conversion rate ({$premiumPercentage}%). Consider promotional offers to convert free users to premium.";
        } elseif ($premiumPercentage > 50) {
            $insights[] = "Strong premium adoption ({$premiumPercentage}%). High user value perception.";
        }

        return $insights;
    }

    private function generateRevenueInsights(array $data): array
    {
        $insights = [];

        $totalRevenue = $data['total_revenue'] ?? 0;
        if ($totalRevenue > 0) {
            $insights[] = "Total revenue: ETB " . number_format($totalRevenue, 2);
        }

        $pending = $data['pending_payments'] ?? 0;
        if ($pending > 0) {
            $insights[] = "ETB " . number_format($pending, 2) . " in pending payments awaiting approval.";
        }

        return $insights;
    }
}
