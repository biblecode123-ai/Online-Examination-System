<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class IntelligenceAlertResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'message' => $this->message,
            'severity' => $this->severity,
            'is_resolved' => $this->is_resolved,
            'created_at' => $this->created_at,
        ];
    }
}
