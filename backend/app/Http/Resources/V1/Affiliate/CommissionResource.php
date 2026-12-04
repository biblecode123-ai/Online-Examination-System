<?php

namespace App\Http\Resources\V1\Affiliate;

use Illuminate\Http\Resources\Json\JsonResource;

class CommissionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'promoter_id' => $this->promoter_id,
            'type' => $this->type,
            'amount' => (float) $this->amount,
            'commission_rate' => (float) $this->commission_rate,
            'currency' => $this->currency,
            'status' => $this->status,
            'description' => $this->description,
            'admin_notes' => $this->admin_notes,
            'approved_at' => $this->approved_at,
            'paid_at' => $this->paid_at,
            'created_at' => $this->created_at,
        ];
    }
}
