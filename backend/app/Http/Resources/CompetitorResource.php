<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompetitorResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'website' => $this->website,
            'logo_url' => $this->logo,
            'category_id' => $this->category_id,
            'category' => $this->whenLoaded('category', fn() => new CompetitorCategoryResource($this->category)),
            'market_share' => $this->threat_score,
            'founded_year' => $this->founded_year,
            'headquarters' => $this->country && $this->city ? "{$this->city}, {$this->country}" : ($this->country ?? $this->city),
            'employee_count' => $this->company_size,
            'funding_stage' => $this->funding_stage ?? 'N/A',
            'total_funding' => $this->total_funding ?? null,
            'target_audience' => $this->target_market,
            'business_model' => $this->business_model,
            'key_investors' => null,
            'is_active' => $this->status !== 'inactive',
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
