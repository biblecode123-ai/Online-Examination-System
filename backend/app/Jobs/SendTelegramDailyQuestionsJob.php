<?php

namespace App\Jobs;

use App\Models\TelegramDailyPost;
use App\Services\Telegram\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendTelegramDailyQuestionsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;
    public $backoff = [60, 300, 900];

    protected $post;

    public function __construct(TelegramDailyPost $post)
    {
        $this->post = $post;
    }

    public function handle(TelegramService $telegramService)
    {
        $this->post->update(['status' => 'sending']);

        $result = $telegramService->sendMessage($this->post->chat_id, $this->post->message_text);

        if ($result['success']) {
            $this->post->update([
                'status' => 'sent',
                'sent_at' => now(),
                'telegram_message_id' => $result['message_id'],
            ]);
        } else {
            $this->post->update([
                'status' => 'failed',
                'error_message' => $result['error'],
            ]);
            Log::error('Failed to send daily questions', ['post_id' => $this->post->id, 'error' => $result['error']]);
        }
    }
}
