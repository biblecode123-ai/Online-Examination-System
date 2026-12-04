<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'price' => (float) $this->price,
            'duration_days' => $this->duration_days,
            'description' => $this->description,
            'is_active' => $this->is_active,
            'trial_type' => $this->trial_type,
            'feature_limits' => $this->feature_limits,
            'has_unlimited_access' => (bool) $this->has_unlimited_access,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
