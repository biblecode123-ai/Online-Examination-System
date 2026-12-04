<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateWithdrawal;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WithdrawalRequested
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateWithdrawal $withdrawal) {}
}
