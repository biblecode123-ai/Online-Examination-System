<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateFraudLog;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class FraudDetected
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateFraudLog $fraudLog) {}
}
