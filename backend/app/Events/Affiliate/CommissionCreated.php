<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateCommission;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CommissionCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateCommission $commission) {}
}
