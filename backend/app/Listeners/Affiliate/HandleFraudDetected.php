<?php

namespace App\Listeners\Affiliate;

use App\Events\Affiliate\FraudDetected;
use Illuminate\Support\Facades\Log;

class HandleFraudDetected
{
    /**
     * Handle the event.
     *
     * Logs fraud detection events with full details for admin review.
     * Fraud resolution is an admin workflow done through the admin API.
     * The initial fraud scan runs via DetectFraud job scheduled daily.
     */
    public function handle(FraudDetected $event): void
    {
        Log::warning('Affiliate fraud detected', [
            'fraud_log_id' => $event->fraudLog->id,
            'promoter_id' => $event->fraudLog->promoter_id,
            'user_id' => $event->fraudLog->user_id,
            'type' => $event->fraudLog->type,
            'severity' => $event->fraudLog->severity,
            'risk_score' => $event->fraudLog->risk_score,
            'evidence' => $event->fraudLog->evidence,
            'description' => $event->fraudLog->description,
            'status' => $event->fraudLog->status,
        ]);
    }
}
