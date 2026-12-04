<?php

namespace App\Services\StudyPlan;

use App\Models\StudyPlanTask;
use App\Models\StudyPlanNotification;
use Carbon\Carbon;

class TaskReminderService
{
    /**
     * Process upcoming task reminders and send notifications.
     *
     * @return int Number of notifications sent
     */
    public function processReminders(): int
    {
        $now = Carbon::now();
        $inFifteen = $now->copy()->addMinutes(15);

        // Find tasks scheduled for today with start_time between now and next 15 minutes and not completed
        $tasks = StudyPlanTask::with(['studyPlan.student'])
            ->where('status', '!=', 'completed')
            ->whereDate('scheduled_date', $now->toDateString())
            ->whereTime('start_time', '>=', $now->toTimeString())
            ->whereTime('start_time', '<=', $inFifteen->toTimeString())
            ->get();

        $count = 0;
        foreach ($tasks as $task) {
            $studyPlan = $task->studyPlan;
            if (!$studyPlan || !$studyPlan->student) {
                continue;
            }

            // Check if reminder already sent
            $exists = StudyPlanNotification::where('study_plan_task_id', $task->id)
                ->where('type', 'reminder')
                ->exists();

            if ($exists) {
                continue;
            }

            StudyPlanNotification::create([
                'user_id' => $studyPlan->student_id,
                'study_plan_id' => $studyPlan->id,
                'study_plan_task_id' => $task->id,
                'type' => 'reminder',
                'title' => 'Reminder: ' . $task->title,
                'message' => "You have an upcoming study task '{$task->title}' at {$task->start_time}.",
                'is_read' => false,
                'data' => [
                    'scheduled_date' => $task->scheduled_date,
                    'start_time' => $task->start_time,
                ],
            ]);

            $count++;
        }

        return $count;
    }
}
