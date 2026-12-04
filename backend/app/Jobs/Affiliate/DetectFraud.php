<?php

namespace App\Jobs\Affiliate;

use App\Services\Affiliate\FraudDetectionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class DetectFraud implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 300;

    public function handle(FraudDetectionService $fraudService): void
    {
        Log::info('Running fraud detection scan...');
        $results = $fraudService->scan();
        Log::info('Fraud detection scan completed', $results);
    }

    public function failed(\Throwable $e): void
    {
        Log::error('Fraud detection scan failed', ['error' => $e->getMessage()]);
    }
}
