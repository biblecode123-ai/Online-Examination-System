<?php

namespace App\Services;

use App\Models\StudyPlan;
use App\Models\StudyPlanTarget;
use App\Models\StudyPlanTask;
use App\Models\StudyPlanAvailability;
use App\Http\Resources\StudyPlanTaskResource;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class StudyPlanService
{
    protected StudyMaterialService $materialService;

    public function __construct(StudyMaterialService $materialService)
    {
        $this->materialService = $materialService;
    }
    /**
     * Generate study tasks automatically using rule-based scheduling.
     *
     * @param  StudyPlan  $studyPlan
     * @return array
     */
    public function generateTasks(StudyPlan $studyPlan): array
    {
        $targets = $studyPlan->targets;
        $availabilities = $studyPlan->availabilities;
        $examDate = $studyPlan->exam_date ? Carbon::parse($studyPlan->exam_date) : null;
        $tasksCreated = [];

        if ($targets->isEmpty()) {
            return ['success' => false, 'message' => 'No targets found for this study plan.'];
        }

        DB::beginTransaction();
        try {
            // Delete existing tasks for this study plan
            StudyPlanTask::where('study_plan_id', $studyPlan->id)->delete();

            $taskOrder = 1;

            foreach ($targets as $target) {
                $targetTasks = $this->generateTasksForTarget($target, $availabilities, $examDate, $taskOrder);
                $tasksCreated = array_merge($tasksCreated, $targetTasks);
                $taskOrder += count($targetTasks);
            }

            DB::commit();

            return [
                'success' => true,
                'message' => 'Tasks generated successfully.',
                'tasks_created' => count($tasksCreated),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Generate tasks for a single target.
     *
     * @param  StudyPlanTarget  $target
     * @param  \Illuminate\Database\Eloquent\Collection  $availabilities
     * @param  Carbon|null  $examDate
     * @param  int  $startOrder
     * @return array
     */
    private function generateTasksForTarget(
        StudyPlanTarget $target,
        $availabilities,
        ?Carbon $examDate,
        int $startOrder
    ): array {
        $tasks = [];
        $targetName = $this->getTargetName($target);
        $studyPlan = $target->studyPlan;

        // Determine number of tasks based on target type
        $taskCount = $this->calculateTaskCount($target);

        // Get available study slots
        $studySlots = $this->calculateStudySlots($availabilities, $examDate);

        // Generate tasks
        for ($i = 0; $i < min($taskCount, count($studySlots)); $i++) {
            $slot = $studySlots[$i];
            $taskTitle = $this->generateTaskTitle($targetName, $i + 1, $taskCount);
            $taskDescription = $this->generateTaskDescription($target, $i + 1);

            $task = StudyPlanTask::create([
                'study_plan_id' => $studyPlan->id,
                'study_plan_target_id' => $target->id,
                'title' => $taskTitle,
                'description' => $taskDescription,
                'scheduled_date' => $slot['date'],
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
                'planned_minutes' => $slot['duration_minutes'],
                'status' => 'pending',
                'sort_order' => $startOrder + $i,
            ]);

            $tasks[] = $task;
        }

        return $tasks;
    }

    /**
     * Get human-readable target name.
     *
     * @param  StudyPlanTarget  $target
     * @return string
     */
    private function getTargetName(StudyPlanTarget $target): string
    {
        switch ($target->target_type) {
            case 'course':
                return $target->course->name ?? 'Course';
            case 'chapter':
                return $target->chapter->name ?? 'Chapter';
            case 'topic':
                return $target->topic->topic_name ?? 'Topic';
            case 'sub_topic':
                return $target->subTopic->name ?? 'SubTopic';
            default:
                return 'Study Material';
        }
    }

    /**
     * Calculate number of tasks needed for a target.
     *
     * @param  StudyPlanTarget  $target
     * @return int
     */
    private function calculateTaskCount(StudyPlanTarget $target): int
    {
        // Rule-based calculation based on target type
        switch ($target->target_type) {
            case 'course':
                return 10; // More sessions for entire course
            case 'chapter':
                return 5; // Moderate sessions for chapter
            case 'topic':
                return 3; // Fewer sessions for topic
            case 'sub_topic':
                return 2; // Minimal sessions for sub-topic
            default:
                return 3;
        }
    }

    /**
     * Calculate available study slots based on availability and exam date.
     *
     * @param  \Illuminate\Database\Eloquent\Collection  $availabilities
     * @param  Carbon|null  $examDate
     * @return array
     */
    private function calculateStudySlots($availabilities, ?Carbon $examDate): array
    {
        $slots = [];
        $startDate = now();
        $endDate = $examDate ? $examDate->subDays(2) : now()->addDays(30); // Stop 2 days before exam

        // If no availabilities, use default evening slots
        if ($availabilities->isEmpty()) {
            $currentDate = $startDate->copy();
            while ($currentDate->lte($endDate)) {
                if ($currentDate->isWeekday()) {
                    $slots[] = [
                        'date' => $currentDate->toDateString(),
                        'start_time' => '18:00',
                        'end_time' => '20:00',
                        'duration_minutes' => 120,
                    ];
                }
                $currentDate->addDay();
            }
            return $slots;
        }

        // Use defined availabilities
        $currentDate = $startDate->copy();
        while ($currentDate->lte($endDate)) {
            $dayOfWeek = $currentDate->dayOfWeek; // 0 = Sunday, 1 = Monday, etc.

            foreach ($availabilities as $availability) {
                if ($availability->day_of_week == $dayOfWeek) {
                    $startTime = Carbon::parse($availability->start_time);
                    $endTime = Carbon::parse($availability->end_time);
                    $durationMinutes = $startTime->diffInMinutes($endTime);

                    $slots[] = [
                        'date' => $currentDate->toDateString(),
                        'start_time' => $availability->start_time,
                        'end_time' => $availability->end_time,
                        'duration_minutes' => $durationMinutes,
                    ];
                }
            }

            $currentDate->addDay();
        }

        return $slots;
    }

    /**
     * Generate task title.
     *
     * @param  string  $targetName
     * @param  int  $current
     * @param  int  $total
     * @return string
     */
    private function generateTaskTitle(string $targetName, int $current, int $total): string
    {
        $progress = "({$current}/$total)";
        return "Study {$targetName} {$progress}";
    }

    /**
     * Generate task description.
     *
     * @param  StudyPlanTarget  $target
     * @param  int  $sessionNumber
     * @return string
     */
    private function generateTaskDescription(StudyPlanTarget $target, int $sessionNumber): string
    {
        $descriptions = [
            'Review key concepts and take notes.',
            'Practice questions and review answers.',
            'Focus on difficult topics and clarify doubts.',
            'Revise previous material and prepare summary.',
            'Take a practice test and analyze performance.',
        ];

        return $descriptions[($sessionNumber - 1) % count($descriptions)];
    }

    /**
     * Get study plan progress statistics.
     *
     * @param  StudyPlan  $studyPlan
     * @return array
     */
    public function getProgress(StudyPlan $studyPlan): array
    {
        $tasks = $studyPlan->tasks;

        $totalTasks = $tasks->count();
        $completedTasks = $tasks->where('status', 'completed')->count();
        $pendingTasks = $tasks->where('status', 'pending')->count();
        $skippedTasks = $tasks->where('status', 'skipped')->count();

        $completionPercentage = $totalTasks > 0
            ? round(($completedTasks / $totalTasks) * 100, 2)
            : 0;

        return [
            'total_tasks' => $totalTasks,
            'completed_tasks' => $completedTasks,
            'pending_tasks' => $pendingTasks,
            'skipped_tasks' => $skippedTasks,
            'completion_percentage' => $completionPercentage,
        ];
    }

    /**
     * Get dashboard summary for authenticated user.
     *
     * @param  int  $userId
     * @return array
     */
    public function getDashboardSummary(int $userId): array
    {
        $activePlans = StudyPlan::where('student_id', $userId)
            ->where('status', 'active')
            ->withCount('tasks')
            ->get();

        $todayTasks = StudyPlanTask::whereHas('studyPlan', function ($query) use ($userId) {
            $query->where('student_id', $userId);
        })
            ->where('scheduled_date', today()->toDateString())
            ->where('status', 'pending')
            ->count();

        $upcomingTasks = StudyPlanTask::whereHas('studyPlan', function ($query) use ($userId) {
            $query->where('student_id', $userId);
        })
            ->where('scheduled_date', '>', today()->toDateString())
            ->where('status', 'pending')
            ->orderBy('scheduled_date')
            ->limit(5)
            ->get();

        $unreadNotifications = \App\Models\StudyPlanNotification::where('user_id', $userId)
            ->where('is_read', false)
            ->count();

        return [
            'active_study_plans' => $activePlans->count(),
            'today_tasks' => $todayTasks,
            'upcoming_tasks' => StudyPlanTaskResource::collection($upcomingTasks),
            'unread_notifications' => $unreadNotifications,
        ];
    }

    /**
     * Get recommended materials for a study task.
     *
     * @param  StudyPlanTask  $task
     * @param  int  $limit
     * @return array
     */
    public function getTaskRecommendedMaterials(StudyPlanTask $task, int $limit = 10): array
    {
        if (!$task->target) {
            return ['materials' => collect(), 'message' => 'No target associated with this task'];
        }

        $materials = $this->materialService->getRecommendedMaterials($task->target, $limit);

        return [
            'materials' => $materials,
            'task_id' => $task->id,
            'target_type' => $task->target->target_type,
            'count' => $materials->count(),
        ];
    }

    /**
     * Get today's tasks with recommended materials.
     *
     * @param  int  $userId
     * @return array
     */
    public function getTodayTasksWithMaterials(int $userId): array
    {
        $todayTasks = StudyPlanTask::whereHas('studyPlan', function ($query) use ($userId) {
            $query->where('student_id', $userId);
        })
            ->where('scheduled_date', today()->toDateString())
            ->where('status', 'pending')
            ->with('target')
            ->get();

        $tasksWithMaterials = $todayTasks->map(function ($task) {
            $materials = $task->target 
                ? $this->materialService->getRecommendedMaterials($task->target, 5)
                : collect();

            return [
                'task' => $task,
                'recommended_materials' => $materials,
            ];
        });

        return [
            'date' => today()->toDateString(),
            'tasks_count' => $todayTasks->count(),
            'tasks_with_materials' => $tasksWithMaterials,
        ];
    }

    /**
     * Get task with completion requirements and recommended materials.
     *
     * @param  StudyPlanTask  $task
     * @return array
     */
    public function getTaskWithRequirementsAndMaterials(StudyPlanTask $task): array
    {
        $materials = $task->target 
            ? $this->materialService->getRecommendedMaterials($task->target, 10)
            : collect();

        $requirements = $task->completionRequirements;

        return [
            'task' => $task,
            'target' => $task->target,
            'recommended_materials' => $materials,
            'completion_requirements' => $requirements,
            'study_sessions' => $task->studySessions()->latest()->limit(10)->get(),
        ];
    }
}
