<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StudyPlanTask;
use App\Models\StudySession;
use App\Services\StudyPlanService;
use Illuminate\Http\Request;
use App\Http\Requests\RescheduleStudyPlanTaskRequest;
use Carbon\Carbon;

class StudyPlanTaskController extends Controller
{
    protected StudyPlanService $studyPlanService;

    public function __construct(StudyPlanService $studyPlanService)
    {
        $this->studyPlanService = $studyPlanService;
    }
    /**
     * Start a study session for a task.
     */
    public function start(Request $request, $id)
    {
        $task = StudyPlanTask::findOrFail($id);

        // Ensure user owns this task via study plan
        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Check if there's already an active session
        $activeSession = StudySession::where('study_plan_task_id', $task->id)
            ->whereNull('ended_at')
            ->first();

        if ($activeSession) {
            return response()->json([
                'message' => 'Task is already in progress',
                'session' => $activeSession
            ], 400);
        }

        $session = StudySession::create([
            'study_plan_task_id' => $task->id,
            'started_at' => now(),
        ]);

        if ($task->status !== 'in_progress') {
            $task->update(['status' => 'in_progress']);
        }

        return response()->json([
            'message' => 'Task started successfully',
            'session' => $session
        ], 200);
    }

    /**
     * Complete a study session and optionally the task itself.
     */
    public function complete(Request $request, $id)
    {
        $task = StudyPlanTask::findOrFail($id);

        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $activeSession = StudySession::where('study_plan_task_id', $task->id)
            ->whereNull('ended_at')
            ->first();

        $now = now();
        $actualMinutes = 0;

        if ($activeSession) {
            $startedAt = Carbon::parse($activeSession->started_at);
            $actualMinutes = $now->diffInMinutes($startedAt);

            $activeSession->update([
                'ended_at' => $now,
                'actual_minutes' => $actualMinutes
            ]);
        }

        $task->update(['status' => 'completed']);

        return response()->json([
            'message' => 'Task completed successfully',
            'session' => $activeSession,
            'task' => $task
        ], 200);
    }

    /**
     * Pause a study session.
     */
    public function pause(Request $request, $id)
    {
        $task = StudyPlanTask::findOrFail($id);

        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $activeSession = StudySession::where('study_plan_task_id', $task->id)
            ->whereNull('ended_at')
            ->first();

        if (!$activeSession) {
            return response()->json(['message' => 'No active session found'], 404);
        }

        $now = now();
        $startedAt = Carbon::parse($activeSession->started_at);
        $actualMinutes = $now->diffInMinutes($startedAt);

        $activeSession->update([
            'ended_at' => $now,
            'actual_minutes' => $actualMinutes
        ]);

        return response()->json([
            'message' => 'Task paused successfully',
            'session' => $activeSession
        ], 200);
    }

    /**
     * Get materials for a study plan task with recommendation engine.
     */
    public function materials($id)
    {
        $task = StudyPlanTask::with('target')->findOrFail($id);

        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $result = $this->studyPlanService->getTaskRecommendedMaterials($task, 10);

        return response()->json([
            'success' => true,
            'data' => $result['materials'],
            'task_id' => $result['task_id'],
            'target_type' => $result['target_type'],
            'count' => $result['count'],
        ], 200);
    }

    /**
     * Get task detail.
     */
    public function show($id)
    {
        $task = StudyPlanTask::with('target')->findOrFail($id);

        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json([
            'success' => true,
            'data' => new \App\Http\Resources\StudyPlanTaskResource($task),
        ]);
    }

    /**
     * Mark task as complete.
     */
    public function markComplete($id)
    {
        $task = StudyPlanTask::findOrFail($id);

        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $task->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Task marked as completed',
            'data' => new \App\Http\Resources\StudyPlanTaskResource($task),
        ]);
    }

    /**
     * Mark task as skipped.
     */
    public function markSkip($id)
    {
        $task = StudyPlanTask::findOrFail($id);

        if ($task->studyPlan->student_id !== auth()->id()) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $task->update([
            'status' => 'skipped',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Task marked as skipped',
            'data' => new \App\Http\Resources\StudyPlanTaskResource($task),
        ]);
    }
}
