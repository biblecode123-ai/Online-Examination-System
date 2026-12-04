<?php

namespace App\Http\Resources\V1\Affiliate;

use Illuminate\Http\Resources\Json\JsonResource;

class ReferralLinkResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'promoter_id' => $this->promoter_id,
            'code' => $this->code,
            'url' => $this->url,
            'campaign' => $this->campaign,
            'utm_source' => $this->utm_source,
            'utm_medium' => $this->utm_medium,
            'utm_campaign' => $this->utm_campaign,
            'utm_term' => $this->utm_term,
            'utm_content' => $this->utm_content,
            'is_active' => $this->is_active,
            'click_count' => $this->click_count,
            'conversion_count' => $this->conversion_count,
            'last_click_at' => $this->last_click_at,
            'created_at' => $this->created_at,
        ];
    }
}
