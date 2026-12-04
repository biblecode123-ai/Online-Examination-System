<?php

namespace App\Http\Resources\V1\Affiliate;

use Illuminate\Http\Resources\Json\JsonResource;

class WalletResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'promoter_id' => $this->promoter_id,
            'pending_balance' => (float) $this->pending_balance,
            'approved_balance' => (float) $this->approved_balance,
            'paid_balance' => (float) $this->paid_balance,
            'withdrawable_balance' => (float) $this->withdrawable_balance,
            'lifetime_earnings' => (float) $this->lifetime_earnings,
            'lifetime_paid' => (float) $this->lifetime_paid,
            'currency' => $this->currency,
            'last_calculated_at' => $this->last_calculated_at,
        ];
    }
}
