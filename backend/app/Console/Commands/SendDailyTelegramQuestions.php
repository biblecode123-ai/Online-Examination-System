<?php

namespace App\Console\Commands;

use App\Jobs\SendTelegramDailyQuestionsJob;
use App\Models\DepartmentTelegramSetting;
use App\Models\TelegramDailyPost;
use App\Services\Telegram\DailyQuestionSelectionService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Scheduler entry point for the Daily Department Quiz (Workflow A).
 *
 * Run every minute by the Laravel scheduler (Kernel registration). For each
 * enabled department whose send_time has arrived (and not already served
 * today — DB-enforced via the unique(department_id, scheduled_date)
 * constraint): selects questions from the existing Ofijan question bank,
 * builds the message, records the post, and dispatches the send job.
 */
class SendDailyTelegramQuestions extends Command
{
    protected $signature = 'telegram:send-daily-questions {--dry-run : Preview what would be sent}';

    protected $description = 'Send daily questions to configured department Telegram groups';

    public function handle(DailyQuestionSelectionService $selectionService)
    {
        if (! config('services.telegram.bot_token')) {
            $this->error('Telegram bot token is not configured.');
            return;
        }

        if (! config('services.telegram.daily_questions_enabled')) {
            $this->line('Telegram daily questions disabled (TELEGRAM_DAILY_QUESTIONS_ENABLED).');
            return;
        }

        $settings = DepartmentTelegramSetting::with('department')
            ->where('enabled', true)
            ->where('daily_quiz_enabled', true)
            ->get();

        foreach ($settings as $setting) {
            $now = Carbon::now($setting->timezone ?: config('app.timezone'));

            // The scheduler ticks every minute; the command matches the exact
            // configured send time (or fires immediately when none is set —
            // the admin then controls timing by enabling/disabling).
            $sendTime = $setting->send_time ? substr($setting->send_time, 0, 5) : null;
            if ($sendTime && $sendTime !== $now->format('H:i')) {
                continue;
            }

            $today = $now->toDateString();

            // Skip when today's post already exists (belt) — the unique
            // constraint is the suspenders. On a duplicate race the create
            // below throws and the loop continues safely.
            $alreadyPosted = TelegramDailyPost::where('telegram_setting_id', $setting->id)
                ->where('scheduled_date', $today)
                ->exists();

            $questions = $selectionService->selectQuestions(
                $setting->department,
                (int) $setting->questions_per_day,
            );

            if ($questions->count() === 0) {
                $this->warn("No eligible questions for department: {$setting->department->name}");
                continue;
            }

            if ($this->option('dry-run')) {
                $this->info("Dry run for {$setting->department->name}: would send {$questions->count()} questions.");
                continue;
            }

            if ($alreadyPosted) {
                continue;
            }

            $message = $this->buildMessage($setting->department->name, $questions, $now);

            try {
                $post = TelegramDailyPost::create([
                    'department_id' => $setting->department_id,
                    'telegram_setting_id' => $setting->id,
                    'chat_id' => $setting->chat_id,
                    'scheduled_for' => $now,
                    'scheduled_date' => $today,
                    'message_text' => $message,
                    'question_count' => $questions->count(),
                ]);
            } catch (\Throwable $e) {
                // Unique-constraint race between two scheduler ticks: another
                // process already created today's post — skip quietly.
                Log::info('Daily post already exists (unique constraint hit)', [
                    'department_id' => $setting->department_id,
                    'scheduled_date' => $today,
                ]);
                continue;
            }

            foreach ($questions as $index => $question) {
                $post->questions()->create([
                    'question_id' => $question->id,
                    'question_order' => $index + 1,
                ]);
            }

            SendTelegramDailyQuestionsJob::dispatch($post);
            $this->info("Dispatched daily post for {$setting->department->name}.");
        }
    }

    /**
     * Build the daily quiz message. TelegramService sends with
     * parse_mode=HTML, so all question/option content is escaped.
     */
    protected function buildMessage(string $departmentName, $questions, Carbon $now): string
    {
        $escape = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $labels = ['A', 'B', 'C', 'D', 'E', 'F'];

        $text = "📚 OFIJAN DAILY QUESTIONS\n\n";
        $text .= "🎓 Department: {$escape($departmentName)}\n";
        $text .= '📅 '.$now->format('F j, Y')."\n\n";

        foreach ($questions->values() as $i => $question) {
            $num = $i + 1;
            $text .= "{$num}️⃣ ".$escape($question->question_text)."\n\n";

            foreach ($question->options->sortBy('id')->values() as $oi => $option) {
                $label = $labels[$oi] ?? '?';
                $text .= "{$label}. ".trim($escape($option->option_text))."\n";
            }

            $text .= "\n";
        }

        $text .= '🎓 Ofijan Exams';

        return $text;
    }
}
