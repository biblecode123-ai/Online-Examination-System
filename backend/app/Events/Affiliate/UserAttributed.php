<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateUserAttribution;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserAttributed
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateUserAttribution $attribution) {}
}
