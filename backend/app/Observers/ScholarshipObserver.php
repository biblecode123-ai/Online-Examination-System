<?php

namespace App\Observers;

use App\Models\Scholarship;
use App\Services\TelegramService;
use Illuminate\Support\Facades\Log;

class ScholarshipObserver
{
    protected TelegramService $telegramService;

    public function __construct(TelegramService $telegramService)
    {
        $this->telegramService = $telegramService;
    }

    /**
     * Handle the Scholarship "created" event.
     */
    public function created(Scholarship $scholarship): void
    {
        Log::info("Scholarship created: {$scholarship->title}. Processing Telegram notifications...");

        // Broadcast to Type-Specific Telegram Channel
        try {
            if ($this->telegramService->sendScholarshipToChannel($scholarship)) {
                $scholarship->telegram_sent_at = now();
                $scholarship->saveQuietly();
                Log::info("Telegram channel broadcast successful for Scholarship ID: {$scholarship->id}");
            }
        } catch (\Exception $e) {
            Log::error("Telegram channel broadcast failed for Scholarship ID: {$scholarship->id}. Error: " . $e->getMessage());
        }
    }
}
