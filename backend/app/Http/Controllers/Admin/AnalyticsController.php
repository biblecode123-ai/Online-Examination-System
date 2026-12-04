<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ExamCategory;
use App\Models\Exam;
use App\Models\Question;
use App\Models\ExamAttempt;
use App\Models\StudentAnswer;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AnalyticsController extends Controller
{
    /**
     * Check if user has admin access
     */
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

    /**
     * Get Exam Category Analytics
     * GET /api/admin/exam-categories/analytics
     */
    public function getCategoryAnalytics(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $categories = ExamCategory::withCount(['exams', 'questions'])
                ->with(['exams' => function ($query) {
                    $query->withCount('examAttempts');
                }])
                ->get()
                ->map(function ($category) {
                    // Calculate total questions through exams
                    $questionsCount = $category->questions_count ?? 0;
                    
                    // Calculate total attempts through exams
                    $attemptsCount = $category->exams->sum(function ($exam) {
                        return $exam->exam_attempts_count ?? 0;
                    });

                    return [
                        'category_name' => $category->name,
                        'exams_count' => $category->exams_count ?? 0,
                        'questions_count' => $questionsCount,
                        'attempts_count' => $attemptsCount,
                    ];
                })
                ->sortByDesc('attempts_count')
                ->values();

            return response()->json($categories, 200);
        } catch (\Exception $e) {
            \Log::error('Admin AnalyticsController::getCategoryAnalytics - Error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve category analytics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get Exam Analytics
     * GET /api/admin/exams/analytics
     */
    public function getExamAnalytics(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $exams = Exam::withCount(['questions', 'examAttempts'])
                ->with('category')
                ->get()
                ->map(function ($exam) {
                    return [
                        'exam_title' => $exam->exam_title,
                        'questions_count' => $exam->questions_count ?? 0,
                        'attempts_count' => $exam->exam_attempts_count ?? 0,
                    ];
                })
                ->sortByDesc('attempts_count')
                ->values();

            return response()->json($exams, 200);
        } catch (\Exception $e) {
            \Log::error('Admin AnalyticsController::getExamAnalytics - Error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve exam analytics',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Get Global Dashboard Stats
     * GET /api/admin/dashboard/stats
     */
    public function getDashboardStats(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            // Use optimized single queries for better performance
            $stats = [
                'total_categories' => ExamCategory::count(),
                'total_exams' => Exam::count(),
                'total_questions' => Question::count(),
                'total_attempts' => ExamAttempt::count(),
            ];

            return response()->json($stats, 200);
        } catch (\Exception $e) {
            \Log::error('Admin AnalyticsController::getDashboardStats - Error: ' . $e->getMessage());
            
            return response()->json([
                'success' => false,
                'message' => 'Failed to retrieve dashboard stats',
                'error' => $e->getMessage()
            ], 500);
        }
    }
}
