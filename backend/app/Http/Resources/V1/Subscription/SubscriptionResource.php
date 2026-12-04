<?php

namespace App\Http\Resources\V1\Subscription;

use Illuminate\Http\Resources\Json\JsonResource;

class SubscriptionResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'plan_id' => $this->plan_id,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'status' => $this->status,
            'source' => $this->source,
            'created_by' => $this->created_by,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'email' => $this->user->email,
                ];
            }),

            'plan' => $this->whenLoaded('plan', function () {
                return [
                    'id' => $this->plan->id,
                    'name' => $this->plan->name,
                    'price' => $this->plan->price,
                    'duration_days' => $this->plan->duration_days,
                ];
            }),

            'creator' => $this->whenLoaded('creator', function () {
                return [
                    'id' => $this->creator->id,
                    'name' => $this->creator->name,
                    'email' => $this->creator->email,
                ];
            }),

            'is_active' => $this->isActive(),
            'is_expired' => $this->end_date <= now(),
            'days_remaining' => $this->end_date > now() ? now()->diffInDays($this->end_date) : 0,
            'duration_days' => $this->start_date->diffInDays($this->end_date),
            'status_label' => $this->getStatusLabel(),
        ];
    }

    private function getStatusLabel()
    {
        $labels = [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'expired' => 'Expired',
            'cancelled' => 'Cancelled',
        ];

        return $labels[$this->status] ?? 'Unknown';
    }
}
