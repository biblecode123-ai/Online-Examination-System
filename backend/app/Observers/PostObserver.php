<?php

namespace App\Observers;

use App\Models\Post;
use App\Services\TelegramService;
use Illuminate\Support\Facades\Log;

class PostObserver
{
    protected $telegramService;

    public function __construct(TelegramService $telegramService)
    {
        $this->telegramService = $telegramService;
    }

    /**
     * Handle the Post "saved" event.
     */
    public function saved(Post $post): void
    {
        // Only trigger if post is published and hasn't been sent to Telegram yet
        if ($post->status === 'published' && is_null($post->telegram_sent_at)) {
            try {
                if ($this->telegramService->sendBlogPostToChannels($post)) {
                    // Use forceFill to avoid triggering the "saved" event again in an infinite loop
                    // or just update the DB directly then refresh the model
                    $post->telegram_sent_at = now();
                    
                    // We use saveQuietly to prevent triggering the observer again
                    $post->saveQuietly();
                    
                    Log::info("Telegram broadcast successful for Post ID: {$post->id}");
                }
            } catch (\Exception $e) {
                Log::error("Telegram broadcast failed for Post ID: {$post->id}. Error: " . $e->getMessage());
            }
        }
    }
}
