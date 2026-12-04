<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LearningProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LearningProfileController extends Controller
{
    protected LearningProfileService $profileService;

    public function __construct(LearningProfileService $profileService)
    {
        $this->profileService = $profileService;
    }

    /**
     * Build/refresh the student's learning profile.
     * POST /api/study-profile/build
     */
    public function build(Request $request): JsonResponse
    {
        try {
            $studentId = $request->user()->id;
            $profile = $this->profileService->buildProfile($studentId);

            return response()->json([
                'success' => true,
                'data' => $profile,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to build learning profile: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get the cached learning profile.
     * GET /api/study-profile
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $studentId = $request->user()->id;
            $profile = $this->profileService->getProfile($studentId);

            return response()->json([
                'success' => true,
                'data' => $profile,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch learning profile: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get the knowledge map (subject → mastery %).
     * GET /api/study-profile/knowledge-map
     */
    public function knowledgeMap(Request $request): JsonResponse
    {
        try {
            $studentId = $request->user()->id;
            $map = $this->profileService->getKnowledgeMap($studentId);

            return response()->json([
                'success' => true,
                'data' => [
                    'student_id' => $studentId,
                    'subjects' => $map,
                    'generated_at' => now()->toDateTimeString(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch knowledge map: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get study priorities based on the knowledge map.
     * GET /api/study-profile/priorities
     */
    public function priorities(Request $request): JsonResponse
    {
        try {
            $studentId = $request->user()->id;
            $priorities = $this->profileService->getStudyPriorities($studentId);

            return response()->json([
                'success' => true,
                'data' => $priorities,
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch study priorities: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Get learning profile for a specific student (admin view).
     * GET /api/study-profile/student/{studentId}
     */
    public function studentProfile(int $studentId): JsonResponse
    {
        try {
            $profile = $this->profileService->getProfile($studentId);
            $knowledgeMap = $this->profileService->getKnowledgeMap($studentId);
            $priorities = $this->profileService->getStudyPriorities($studentId);

            return response()->json([
                'success' => true,
                'data' => [
                    'profile' => $profile,
                    'knowledge_map' => $knowledgeMap,
                    'priorities' => $priorities,
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json(['message' => 'Failed to fetch student profile: ' . $e->getMessage()], 500);
        }
    }
}
