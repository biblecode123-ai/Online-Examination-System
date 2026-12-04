<?php

namespace App\Jobs;

use App\Models\TelegramQuestionDelivery;
use App\Services\Telegram\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Sends one new-question notification to one student and records the outcome
 * on the delivery ledger row (the idempotency record).
 *
 * Retry policy: temporary failures (network, 5xx, 429) throw so the queue
 * retries with backoff; permanent failures (bot blocked, chat gone, invalid
 * chat) mark the delivery `failed` and never retry.
 */
class SendNewQuestionNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(public TelegramQuestionDelivery $delivery)
    {
    }

    public function handle(TelegramService $telegram): void
    {
        $delivery = $this->delivery->fresh();

        // Already handled (concurrent worker, manual mark, retry race): skip.
        if (! $delivery || in_array($delivery->status, ['sent', 'skipped'], true)) {
            return;
        }

        $question = $delivery->question()
            ->with('options')
            ->first();

        if (! $question || ! $question->approved) {
            // Un-published or deleted between event and send: skip quietly.
            $delivery->update(['status' => 'skipped']);
            return;
        }

        $delivery->update([
            'status' => 'sending',
            'attempts' => $delivery->attempts + 1,
        ]);

        $message = $this->buildMessage($question);
        $result = $telegram->sendMessage($delivery->telegram_chat_id, $message);

        if ($result['success'] ?? false) {
            $delivery->update([
                'status' => 'sent',
                'sent_at' => now(),
                'telegram_message_id' => (string) ($result['message_id'] ?? ''),
                'error_message' => null,
            ]);
            return;
        }

        $error = (string) ($result['error'] ?? 'unknown Telegram error');
        $delivery->update([
            'status' => $this->isPermanent($error) ? 'failed' : 'pending',
            'error_message' => $error,
        ]);

        if ($this->isPermanent($error)) {
            Log::warning('New-question notification permanently failed', [
                'delivery_id' => $delivery->id,
                'question_id' => $delivery->question_id,
                'user_id' => $delivery->user_id,
                'error_category' => 'permanent',
            ]);
            return;
        }

        // Temporary failure: throw so the queue retries with backoff.
        throw new \RuntimeException("Temporary Telegram failure: {$error}");
    }

    /**
     * Telegram permanent error signatures (bot blocked, chat invalid/gone,
     * bot kicked from chat). Anything else is treated as temporary.
     */
    protected function isPermanent(string $error): bool
    {
        return (bool) preg_match(
            '/blocked|kicked|chat not found|user is deactivated|invalid chat|bot was blocked/i',
            $error,
        );
    }

    protected function buildMessage($question): string
    {
        // TelegramService sends with parse_mode=HTML; question/option text is
        // user-entered and may contain <, > or & — escape it or Telegram
        // rejects the whole message with a 400 ("can't parse entities").
        $escape = fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');

        $appName = config('app.name', 'Ofijan');
        $frontendUrl = rtrim((string) config('app.frontend_url', ''), '/');

        $text = "📚 New Question Added!\n\n";
        $text .= "A new question is now available on {$appName}.\n\n";
        $text .= 'Question:'."\n".$escape($question->question_text)."\n\n";

        $labels = ['A', 'B', 'C', 'D', 'E', 'F'];
        foreach ($question->options->sortBy('id')->values() as $i => $option) {
            $label = $labels[$i] ?? '?';
            $text .= "{$label}. ".trim($escape($option->option_text))."\n";
        }

        // exam_id only exists on schemas that kept the legacy column; on
        // pivot-only schemas resolve the first linked exam from the pivot so
        // the deep link still works.
        $examId = $question->exam_id ?: $question->exams()->first()?->id;
        if ($frontendUrl !== '' && $examId) {
            $text .= "\n👉 Practice this question on Ofijan: {$frontendUrl}/exam/{$examId}/select-mode";
        }

        return $text;
    }

    public function failed(\Throwable $exception): void
    {
        // All retries exhausted on a temporary failure.
        $this->delivery->update([
            'status' => 'failed',
            'error_message' => substr($exception->getMessage(), 0, 500),
        ]);

        Log::error('New-question notification failed permanently', [
            'delivery_id' => $this->delivery->id,
            'question_id' => $this->delivery->question_id,
            'user_id' => $this->delivery->user_id,
            'error_category' => 'retries_exhausted',
        ]);
    }

    public function tags(): array
    {
        return ['telegram', 'new-question'];
    }
}
