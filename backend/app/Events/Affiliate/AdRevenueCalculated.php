<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateAdRevenue;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdRevenueCalculated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateAdRevenue $adRevenue) {}
}
