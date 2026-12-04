<?php

namespace App\Http\Resources\V1\Affiliate;

use Illuminate\Http\Resources\Json\JsonResource;

class ClickResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'referral_link_id' => $this->referral_link_id,
            'visitor_id' => $this->visitor_id,
            'device_type' => $this->device_type,
            'browser' => $this->browser,
            'platform' => $this->platform,
            'country' => $this->country,
            'landing_page' => $this->landing_page,
            'is_unique' => $this->is_unique,
            'is_converted' => $this->is_converted,
            'clicked_at' => $this->clicked_at,
        ];
    }
}
