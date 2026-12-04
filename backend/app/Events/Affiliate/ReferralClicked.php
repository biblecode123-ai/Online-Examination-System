<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateClick;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReferralClicked
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateClick $click) {}
}
