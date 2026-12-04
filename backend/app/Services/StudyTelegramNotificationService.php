<?php

namespace App\Services;

use App\Models\StudyPlan;
use App\Models\StudyPlanTask;
use App\Models\StudyQuiz;
use App\Models\User;
use Illuminate\Support\Facades\Log;

class StudyTelegramNotificationService
{
    public function __construct(
        protected TelegramService $telegramService
    ) {}

    /**
     * Send task reminder for today's pending tasks.
     */
    public function sendTaskReminder(StudyPlanTask $task): bool
    {
        $user = $task->studyPlan->student;

        if (!$user || !$user->telegram_chat_id) {
            return false;
        }

        $target = $task->target;
        $topicName = '';
        if ($target) {
            if ($target->topic) $topicName = $target->topic->topic_name ?? '';
            elseif ($target->course) $topicName = $target->course->course_name ?? '';
            elseif ($target->chapter) $topicName = $target->chapter->chapter_name ?? '';
        }

        $text = "📚 <b>Study Task Reminder</b>\n\n";
        $text .= "📝 Task: <b>{$task->title}</b>\n";
        if ($topicName) {
            $text .= "📂 Topic: {$topicName}\n";
        }
        if ($task->planned_minutes) {
            $text .= "⏱ Estimated time: {$task->planned_minutes} minutes\n";
        }
        $text .= "\n💪 Keep up the great work!";

        return $this->telegramService->sendMessage($user->telegram_chat_id, $text);
    }

    /**
     * Send daily summary of pending tasks across all active plans.
     */
    public function sendDailySummary(int $userId): bool
    {
        $user = User::find($userId);

        if (!$user || !$user->telegram_chat_id) {
            return false;
        }

        $pendingTasks = StudyPlanTask::whereHas('studyPlan', function ($q) use ($userId) {
            $q->where('student_id', $userId)->where('status', 'active');
        })
            ->where('status', 'pending')
            ->where('scheduled_date', '<=', now()->toDateString())
            ->count();

        $activePlans = StudyPlan::where('student_id', $userId)
            ->where('status', 'active')
            ->count();

        $text = "🌅 <b>Good morning, {$user->name}!</b>\n\n";
        $text .= "📊 <b>Today's Study Summary</b>\n";
        $text .= "• Active plans: {$activePlans}\n";
        $text .= "• Tasks due today: {$pendingTasks}\n\n";

        if ($pendingTasks > 0) {
            $text .= "🔥 You have {$pendingTasks} task(s) to complete. Let's go!";
        } else {
            $text .= "✅ All caught up! Great job staying on track.";
        }

        return $this->telegramService->sendMessage($user->telegram_chat_id, $text);
    }

    /**
     * Send quiz completion notification.
     */
    public function sendQuizCompletion(StudyQuiz $quiz): bool
    {
        $user = $quiz->student;

        if (!$user || !$user->telegram_chat_id) {
            return false;
        }

        $percentage = $quiz->size > 0 ? round(($quiz->score / $quiz->size) * 100, 2) : 0;

        $emoji = match(true) {
            $percentage >= 80 => '🎉',
            $percentage >= 60 => '👍',
            $percentage >= 40 => '📖',
            default => '💪',
        };

        $text = "{$emoji} <b>Quiz Completed!</b>\n\n";
        $text .= "📊 Score: <b>{$quiz->score}/{$quiz->size}</b> ({$percentage}%)\n";

        if ($percentage >= 80) {
            $text .= "\n🏆 Excellent work! Keep it up!";
        } elseif ($percentage >= 60) {
            $text .= "\n👏 Good job! A bit more practice will make it perfect.";
        } else {
            $text .= "\n📖 Keep studying! You'll get there.";
        }

        return $this->telegramService->sendMessage($user->telegram_chat_id, $text);
    }

    /**
     * Send plan pause/resume notification.
     */
    public function sendPlanStatusChange(StudyPlan $plan, string $action): bool
    {
        $user = $plan->student;

        if (!$user || !$user->telegram_chat_id) {
            return false;
        }

        $text = match($action) {
            'paused' => "⏸ <b>Study Plan Paused</b>\n\nYour study plan has been paused. Use the app to resume when you're ready.",
            'resumed' => "▶️ <b>Study Plan Resumed</b>\n\nYour study plan is active again. Keep pushing forward!",
            default => '',
        };

        if (empty($text)) return false;

        return $this->telegramService->sendMessage($user->telegram_chat_id, $text);
    }

    /**
     * Send streak notification.
     */
    public function sendStreakNotification(int $userId, int $streakDays): bool
    {
        $user = User::find($userId);

        if (!$user || !$user->telegram_chat_id) {
            return false;
        }

        if ($streakDays < 2) return false;

        $text = "🔥 <b>{$streakDays}-Day Study Streak!</b>\n\n";
        $text .= "You've studied for {$streakDays} consecutive days. Amazing dedication!\n\n";
        $text .= "Keep the momentum going!";

        return $this->telegramService->sendMessage($user->telegram_chat_id, $text);
    }

    /**
     * Send all pending reminders for tasks scheduled today.
     */
    public function sendPendingReminders(): int
    {
        $tasks = StudyPlanTask::whereHas('studyPlan', function ($q) {
            $q->where('status', 'active');
        })
            ->where('status', 'pending')
            ->where('scheduled_date', '<=', now()->toDateString())
            ->with('studyPlan.student')
            ->get();

        $sent = 0;
        foreach ($tasks as $task) {
            if ($this->sendTaskReminder($task)) {
                $sent++;
            }
        }

        Log::info("Study Telegram reminders sent: {$sent}");
        return $sent;
    }
}
