<?php

namespace App\Events\Affiliate;

use App\Models\Affiliate\AffiliateWallet;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class WalletUpdated
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public AffiliateWallet $wallet, public string $action, public float $amount) {}
}
