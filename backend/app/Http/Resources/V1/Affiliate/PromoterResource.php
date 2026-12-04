<?php

namespace App\Http\Resources\V1\Affiliate;

use App\Http\Resources\UserResource;
use Illuminate\Http\Resources\Json\JsonResource;

class PromoterResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'promoter_code' => $this->promoter_code,
            'status' => $this->status,
            'payment_email' => $this->payment_email,
            'payment_phone' => $this->payment_phone,
            'payment_method' => $this->payment_method,
            'notes' => $this->notes,
            'approved_at' => $this->approved_at,
            'suspended_at' => $this->suspended_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'user' => $this->whenLoaded('user', fn () => new UserResource($this->user)),
            'wallet' => $this->whenLoaded('wallet', fn () => new WalletResource($this->wallet)),
            'approver' => $this->whenLoaded('approver', fn () => [
                'id' => $this->approver->id,
                'name' => $this->approver->name,
            ]),
        ];
    }
}
