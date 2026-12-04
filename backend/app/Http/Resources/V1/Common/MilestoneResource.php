<?php

namespace App\Http\Resources\V1\Common;

use Illuminate\Http\Resources\Json\JsonResource;
use App\Http\Resources\V1\Auth\UserResource;

class MilestoneResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'encoder_id' => $this->encoder_id,
            'encoder' => new UserResource($this->whenLoaded('encoder')),
            'title' => $this->title,
            'description' => $this->description,
            'target_type' => $this->target_type,
            'target_count' => $this->target_count,
            'current_count' => $this->current_count,
            'period_start' => $this->period_start ? $this->period_start->format('Y-m-d') : null,
            'period_end' => $this->period_end ? $this->period_end->format('Y-m-d') : null,
            'status' => $this->status,
            'is_active' => $this->isActive(),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
