<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateVisitor;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class VisitorCreated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateVisitor $visitor) {}
}
