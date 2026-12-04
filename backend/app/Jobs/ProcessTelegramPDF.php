<?php

namespace App\Jobs;

use App\Services\PDFService;
use App\Services\TelegramService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessTelegramPDF implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected $chatId;
    protected $imageUrls;
    protected $mode;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($chatId, array $imageUrls, $mode = 'structured')
    {
        $this->chatId = $chatId;
        $this->imageUrls = $imageUrls;
        $this->mode = $mode;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle(PDFService $pdfService, TelegramService $telegramService)
    {
        try {
            Log::info("Generating PDF for Telegram user {$this->chatId} with {$this->mode} layout.");

            $result = $pdfService->generateFromImages($this->imageUrls, $this->mode);
            
            $fullUrl = config('app.url') . $result['url'];

            // 1. Send the document directly
            $telegramService->sendDocument(
                $this->chatId, 
                $result['path'], 
                "✅ <b>Your PDF is ready!</b>\n\nMethod: {$this->mode} layout\nImages: " . count($this->imageUrls)
            );
            
            // 2. Provide a backup link
            // $telegramService->sendMessage($this->chatId, "🔗 <b>Backup Link:</b>\n" . $fullUrl);

        } catch (\Exception $e) {
            Log::error("Failed to process Telegram PDF for {$this->chatId}: " . $e->getMessage());
            $telegramService->sendMessage($this->chatId, "❌ Sorry, I encountered an error while generating your PDF. Please try again later.");
        }
    }
}
