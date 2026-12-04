<?php

namespace App\Http\Resources\V1\Affiliate;

use App\Http\Resources\UserResource;
use Illuminate\Http\Resources\Json\JsonResource;

class AttributionResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'promoter_id' => $this->promoter_id,
            'referral_link_id' => $this->referral_link_id,
            'attribution_model' => $this->attribution_model,
            'source' => $this->source,
            'campaign' => $this->campaign,
            'medium' => $this->medium,
            'is_permanent' => $this->is_permanent,
            'attributed_at' => $this->attributed_at,
            'user' => $this->whenLoaded('user', fn () => new UserResource($this->user)),
        ];
    }
}
