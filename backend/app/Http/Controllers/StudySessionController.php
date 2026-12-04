<?php

namespace App\Http\Controllers;

use App\Services\StudySessionTrackingService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class StudySessionController extends Controller
{
    protected StudySessionTrackingService $sessionService;

    public function __construct(StudySessionTrackingService $sessionService)
    {
        $this->sessionService = $sessionService;
    }

    /**
     * Start a study session.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function start(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_type' => 'required|in:note_viewed,material_opened,pdf_opened,video_viewed,practice_session,quiz_session,revision_session',
            'study_plan_task_id' => 'nullable|exists:study_plan_tasks,id',
            'study_material_id' => 'nullable|exists:study_materials,id',
            'metadata' => 'nullable|array',
        ]);

        try {
            $session = $this->sessionService->startSession(
                auth()->id(),
                $validated['session_type'],
                $validated
            );

            return response()->json([
                'success' => true,
                'message' => 'Session started successfully',
                'data' => $session,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to start session',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * End a study session.
     *
     * @param Request $request
     * @param int $id
     * @return JsonResponse
     */
    public function end(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'ended_at' => 'nullable|date',
            'completion_percentage' => 'nullable|integer|min:0|max:100',
        ]);

        try {
            $session = \App\Models\StudySession::findOrFail($id);
            $session = $this->sessionService->endSession($session, $validated);

            return response()->json([
                'success' => true,
                'message' => 'Session ended successfully',
                'data' => $session,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to end session',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Track material view.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function trackMaterialView(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'study_material_id' => 'required|exists:study_materials,id',
            'study_plan_task_id' => 'nullable|exists:study_plan_tasks,id',
            'metadata' => 'nullable|array',
        ]);

        try {
            $session = $this->sessionService->trackMaterialView(
                auth()->id(),
                $validated['study_material_id'],
                $validated
            );

            return response()->json([
                'success' => true,
                'message' => 'Material view tracked successfully',
                'data' => $session,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to track material view',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Track PDF open.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function trackPdfOpen(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'study_material_id' => 'required|exists:study_materials,id',
            'study_plan_task_id' => 'nullable|exists:study_plan_tasks,id',
            'metadata' => 'nullable|array',
        ]);

        try {
            $session = $this->sessionService->trackPdfOpen(
                auth()->id(),
                $validated['study_material_id'],
                $validated
            );

            return response()->json([
                'success' => true,
                'message' => 'PDF open tracked successfully',
                'data' => $session,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to track PDF open',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Track video view.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function trackVideoView(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'study_material_id' => 'required|exists:study_materials,id',
            'study_plan_task_id' => 'nullable|exists:study_plan_tasks,id',
            'metadata' => 'nullable|array',
        ]);

        try {
            $session = $this->sessionService->trackVideoView(
                auth()->id(),
                $validated['study_material_id'],
                $validated
            );

            return response()->json([
                'success' => true,
                'message' => 'Video view tracked successfully',
                'data' => $session,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to track video view',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get user's study sessions.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request): JsonResponse
    {
        $filters = [
            'session_type' => $request->get('session_type'),
            'study_plan_task_id' => $request->get('study_plan_task_id'),
            'study_material_id' => $request->get('study_material_id'),
            'date_from' => $request->get('date_from'),
            'date_to' => $request->get('date_to'),
        ];

        $perPage = $request->get('per_page', 20);
        $sessions = $this->sessionService->getUserSessions(auth()->id(), $filters, $perPage);

        return response()->json([
            'success' => true,
            'data' => $sessions,
        ]);
    }

    /**
     * Get user study statistics.
     *
     * @param Request $request
     * @return JsonResponse
     */
    public function statistics(Request $request): JsonResponse
    {
        $filters = [
            'date_from' => $request->get('date_from'),
            'date_to' => $request->get('date_to'),
        ];

        $statistics = $this->sessionService->getUserStudyStatistics(auth()->id(), $filters);

        return response()->json([
            'success' => true,
            'data' => $statistics,
        ]);
    }

    /**
     * Get task study statistics.
     *
     * @param int $taskId
     * @return JsonResponse
     */
    public function taskStatistics(int $taskId): JsonResponse
    {
        $task = \App\Models\StudyPlanTask::findOrFail($taskId);

        // Authorization check
        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 403);
        }

        $statistics = $this->sessionService->getTaskStudyStatistics($taskId);

        return response()->json([
            'success' => true,
            'data' => $statistics,
        ]);
    }

    /**
     * Check task completion requirements.
     *
     * @param int $taskId
     * @return JsonResponse
     */
    public function checkRequirements(int $taskId): JsonResponse
    {
        $task = \App\Models\StudyPlanTask::findOrFail($taskId);

        // Authorization check
        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized',
            ], 403);
        }

        $results = $this->sessionService->checkTaskCompletionRequirements($task);
        $allMet = $this->sessionService->areAllRequirementsMet($task);

        return response()->json([
            'success' => true,
            'data' => [
                'requirements' => $results,
                'all_requirements_met' => $allMet,
            ],
        ]);
    }

    /**
     * Send a heartbeat to keep the study session alive.
     */
    public function heartbeat(Request $request, int $id): JsonResponse
    {
        $session = \App\Models\StudySession::findOrFail($id);

        if ($session->user_id !== auth()->id()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $session = $this->sessionService->heartbeat($session);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $session->id,
                'status' => $session->status,
                'active_seconds' => $session->active_seconds,
                'last_activity_at' => $session->last_activity_at?->toISOString(),
            ],
        ]);
    }

    /**
     * Pause a session (tab hidden / inactivity).
     */
    public function pause(Request $request, int $id): JsonResponse
    {
        $session = \App\Models\StudySession::findOrFail($id);

        if ($session->user_id !== auth()->id()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $session = $this->sessionService->pauseSession($session);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $session->id,
                'status' => $session->status,
                'active_seconds' => $session->active_seconds,
            ],
        ]);
    }

    /**
     * Update reading progress percentage.
     */
    public function progress(Request $request, int $id): JsonResponse
    {
        $validated = $request->validate([
            'progress_percent' => 'required|integer|min:0|max:100',
        ]);

        $session = \App\Models\StudySession::findOrFail($id);

        if ($session->user_id !== auth()->id()) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 403);
        }

        $session = $this->sessionService->updateProgress($session, $validated['progress_percent']);

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $session->id,
                'progress_percent' => $session->progress_percent,
            ],
        ]);
    }
}
