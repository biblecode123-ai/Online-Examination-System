<?php

namespace App\Jobs;

use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * SendTelegramMessageJob — queueable wrapper around TelegramService::sendMessage.
 *
 * Telegram API calls take 200-500ms each; admin alerts loop over every admin.
 * Running them inline blocked API responses (registration, payment approval).
 * Dispatch this job instead so the HTTP round-trip happens on the queue.
 *
 * Usage:
 *   SendTelegramMessageJob::dispatch($chatId, $text);
 */
class SendTelegramMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted
     */
    public int $tries = 3;

    /**
     * Seconds to wait before retrying
     */
    public int $backoff = 30;

    /**
     * Max seconds the job should run
     */
    public int $timeout = 30;

    protected string|int $chatId;
    protected string $text;
    protected array $options;

    public function __construct(string|int $chatId, string $text, array $options = [])
    {
        $this->chatId = $chatId;
        $this->text = $text;
        $this->options = $options;
    }

    public function handle(TelegramService $telegram): void
    {
        $sent = $telegram->sendMessage($this->chatId, $this->text, $this->options);

        if (! $sent) {
            // Throw so the queue retries (TelegramService logs the cause itself)
            throw new \RuntimeException("Telegram message delivery failed for chat {$this->chatId}");
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::error('SendTelegramMessageJob failed permanently', [
            'error' => $exception->getMessage(),
        ]);
    }

    public function tags(): array
    {
        return ['telegram'];
    }
}
