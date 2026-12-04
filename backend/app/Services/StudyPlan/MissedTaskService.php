<?php

namespace App\Services\StudyPlan;

use App\Models\StudyPlanTask;
use App\Models\StudyPlanNotification;
use Carbon\Carbon;

class MissedTaskService
{
    /**
     * Process missed tasks and send notifications.
     *
     * @return int Number of notifications sent
     */
    public function processMissedTasks(): int
    {
        $now = Carbon::now();

        // Find tasks where end time has passed and status is not completed
        $tasks = StudyPlanTask::with(['studyPlan.student'])
            ->where('status', '!=', 'completed')
            ->where(function ($query) use ($now) {
                $query->whereDate('scheduled_date', '<', $now->toDateString())
                      ->orWhere(function ($q) use ($now) {
                          $q->whereDate('scheduled_date', $now->toDateString())
                            ->whereTime('end_time', '<', $now->toTimeString());
                      });
            })
            ->get();

        $count = 0;
        foreach ($tasks as $task) {
            $studyPlan = $task->studyPlan;
            if (!$studyPlan || !$studyPlan->student) {
                continue;
            }

            // Check if missed notification already sent
            $existingMissed = StudyPlanNotification::where('study_plan_task_id', $task->id)
                ->where('type', 'missed')
                ->exists();

            if ($existingMissed) {
                continue;
            }

            // Update task status to missed
            $task->update(['status' => 'missed']);

            // Create missed notification
            StudyPlanNotification::create([
                'user_id' => $studyPlan->student_id,
                'study_plan_id' => $studyPlan->id,
                'study_plan_task_id' => $task->id,
                'type' => 'missed',
                'title' => 'Missed Study Task: ' . $task->title,
                'message' => "It looks like you missed your task '{$task->title}'. Would you like to reschedule it?",
                'is_read' => false,
                'data' => [
                    'scheduled_date' => $task->scheduled_date,
                    'end_time' => $task->end_time,
                ],
            ]);

            // Create suggestion notification to reschedule
            StudyPlanNotification::create([
                'user_id' => $studyPlan->student_id,
                'study_plan_id' => $studyPlan->id,
                'study_plan_task_id' => $task->id,
                'type' => 'suggestion',
                'title' => 'Reschedule Task: ' . $task->title,
                'message' => "We suggest rescheduling your missed task '{$task->title}' to keep your study plan on track.",
                'is_read' => false,
                'data' => [
                    'suggested_action' => 'reschedule',
                ],
            ]);

            $count++;
        }

        return $count;
    }
}
