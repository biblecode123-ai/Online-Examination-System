<?php

namespace App\Http\Resources\V1\Affiliate;

use Illuminate\Http\Resources\Json\JsonResource;

class FraudLogResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'promoter_id' => $this->promoter_id,
            'user_id' => $this->user_id,
            'type' => $this->type,
            'severity' => $this->severity,
            'description' => $this->description,
            'evidence' => $this->evidence,
            'risk_score' => (float) $this->risk_score,
            'status' => $this->status,
            'resolution_notes' => $this->resolution_notes,
            'created_at' => $this->created_at,
        ];
    }
}
