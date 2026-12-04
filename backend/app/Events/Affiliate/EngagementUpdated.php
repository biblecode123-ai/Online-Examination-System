<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateUserEngagement;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class EngagementUpdated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateUserEngagement $engagement) {}
}
