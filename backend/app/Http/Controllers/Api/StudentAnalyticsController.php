<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\StudentAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class StudentAnalyticsController extends Controller
{
    public function __construct(
        protected StudentAnalyticsService $analyticsService
    ) {}

    /**
     * Get comprehensive analytics for the authenticated student.
     */
    public function overview(): JsonResponse
    {
        $studentId = auth()->id();
        $analytics = Cache::remember("student_analytics_overview_{$studentId}", 300, function () use ($studentId) {
            return $this->analyticsService->getStudentAnalytics($studentId);
        });

        return response()->json([
            'success' => true,
            'data' => $analytics,
        ]);
    }

    /**
     * Get quiz summary.
     */
    public function quizSummary(): JsonResponse
    {
        $studentId = auth()->id();
        $data = Cache::remember("student_quiz_summary_{$studentId}", 300, function () use ($studentId) {
            return $this->analyticsService->getQuizSummary($studentId);
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get study session summary.
     */
    public function studySummary(): JsonResponse
    {
        $studentId = auth()->id();
        $data = Cache::remember("student_study_summary_{$studentId}", 300, function () use ($studentId) {
            return $this->analyticsService->getStudySummary($studentId);
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get topic mastery breakdown.
     */
    public function topicMastery(): JsonResponse
    {
        $studentId = auth()->id();
        $data = Cache::remember("student_topic_mastery_{$studentId}", 300, function () use ($studentId) {
            return $this->analyticsService->getTopicMasterySummary($studentId);
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get weak and strong areas.
     */
    public function areas(): JsonResponse
    {
        $studentId = auth()->id();
        $data = Cache::remember("student_areas_{$studentId}", 300, function () use ($studentId) {
            return [
                'weak' => $this->analyticsService->getWeakAreas($studentId),
                'strong' => $this->analyticsService->getStrongAreas($studentId),
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get study streak.
     */
    public function streak(): JsonResponse
    {
        $studentId = auth()->id();
        $data = Cache::remember("student_streak_{$studentId}", 300, function () use ($studentId) {
            return $this->analyticsService->getStudyStreak($studentId);
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get weekly activity.
     */
    public function weeklyActivity(): JsonResponse
    {
        $studentId = auth()->id();
        $data = Cache::remember("student_weekly_activity_{$studentId}", 300, function () use ($studentId) {
            return $this->analyticsService->getWeeklyActivity($studentId);
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get improvement trend.
     */
    public function improvementTrend(): JsonResponse
    {
        $studentId = auth()->id();
        $data = Cache::remember("student_improvement_trend_{$studentId}", 300, function () use ($studentId) {
            return $this->analyticsService->getImprovementTrend($studentId);
        });

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * Get analytics for a specific student (admin/teacher).
     */
    public function forStudent(int $studentId): JsonResponse
    {
        $analytics = Cache::remember("student_analytics_overview_{$studentId}", 300, function () use ($studentId) {
            return $this->analyticsService->getStudentAnalytics($studentId);
        });

        return response()->json([
            'success' => true,
            'data' => $analytics,
        ]);
    }
}
