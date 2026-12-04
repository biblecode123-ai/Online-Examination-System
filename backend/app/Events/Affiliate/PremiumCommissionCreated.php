<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliatePremiumCommission;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PremiumCommissionCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliatePremiumCommission $premiumCommission) {}
}
