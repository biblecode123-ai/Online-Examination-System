<?php

namespace App\Http\Controllers\Api\V1\Dashboard;

use App\Http\Controllers\Api\V1\BaseController;
use App\Models\Exam;
use App\Models\ExamAttempt;
use App\Models\ExamCategory;
use App\Models\Question;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class AdminAnalyticsController extends BaseController
{
    private function checkAdmin(): ?JsonResponse
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('admin')) {
            return $this->forbiddenResponse('Admin access required');
        }
        return null;
    }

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
                    $questionsCount = $category->questions_count ?? 0;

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

            return $this->successResponse($categories);
        } catch (\Exception $e) {
            \Log::error('AdminAnalyticsController::getCategoryAnalytics - Error: ' . $e->getMessage());

            return $this->errorResponse('Failed to retrieve category analytics', 500);
        }
    }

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

            return $this->successResponse($exams);
        } catch (\Exception $e) {
            \Log::error('AdminAnalyticsController::getExamAnalytics - Error: ' . $e->getMessage());

            return $this->errorResponse('Failed to retrieve exam analytics', 500);
        }
    }

    public function getDashboardStats(): JsonResponse
    {
        if ($response = $this->checkAdmin()) {
            return $response;
        }

        try {
            $stats = [
                'total_categories' => ExamCategory::count(),
                'total_exams' => Exam::count(),
                'total_questions' => Question::count(),
                'total_attempts' => ExamAttempt::count(),
            ];

            return $this->successResponse($stats);
        } catch (\Exception $e) {
            \Log::error('AdminAnalyticsController::getDashboardStats - Error: ' . $e->getMessage());

            return $this->errorResponse('Failed to retrieve dashboard stats', 500);
        }
    }
}
