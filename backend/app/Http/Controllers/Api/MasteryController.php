<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MasteryEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MasteryController extends Controller
{
    protected MasteryEngineService $masteryService;

    public function __construct(MasteryEngineService $masteryService)
    {
        $this->masteryService = $masteryService;
    }

    /**
     * Calculate and return the student's overall mastery profile.
     * POST /api/study-mastery/calculate
     */
    public function calculate(Request $request): JsonResponse
    {
        try {
            $studentId = $request->user()->id;
            $mastery = $this->masteryService->calculateMastery($studentId);

            return response()->json([
                'success' => true,
                'data' => $mastery,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to calculate mastery: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get the student's cached mastery profile.
     * GET /api/study-mastery/profile
     */
    public function profile(Request $request): JsonResponse
    {
        try {
            $studentId = $request->user()->id;
            $profile = $this->masteryService->getMasteryProfile($studentId);

            if (!$profile) {
                return response()->json([
                    'success' => true,
                    'data' => null,
                    'message' => 'No mastery profile found. Call POST /study-mastery/calculate first.',
                ]);
            }

            return response()->json([
                'success' => true,
                'data' => $profile,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch mastery profile: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get mastery breakdown by course.
     * GET /api/study-mastery/by-course
     */
    public function byCourse(Request $request): JsonResponse
    {
        try {
            $studentId = $request->user()->id;
            $masteries = $this->masteryService->getCourseMasteries($studentId);

            return response()->json([
                'success' => true,
                'data' => $masteries,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch course masteries: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get mastery breakdown by topic, optionally filtered by course.
     * GET /api/study-mastery/by-topic?course_id=1
     */
    public function byTopic(Request $request): JsonResponse
    {
        try {
            $studentId = $request->user()->id;
            $courseId = $request->query('course_id');
            $masteries = $this->masteryService->getTopicMasteries($studentId, $courseId);

            return response()->json([
                'success' => true,
                'data' => $masteries,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch topic masteries: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get mastery summary for a specific student (admin view).
     * GET /api/study-mastery/student/{studentId}
     */
    public function studentMastery(int $studentId): JsonResponse
    {
        try {
            $profile = $this->masteryService->getMasteryProfile($studentId);
            $courseMasteries = $this->masteryService->getCourseMasteries($studentId);
            $topicMasteries = $this->masteryService->getTopicMasteries($studentId);

            return response()->json([
                'success' => true,
                'data' => [
                    'overall' => $profile,
                    'by_course' => $courseMasteries,
                    'by_topic' => $topicMasteries,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch student mastery: ' . $e->getMessage()], 500);
        }
    }
}
