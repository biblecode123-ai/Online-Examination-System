<?php

namespace App\Http\Resources\V1\Ad;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'description' => $this->description,
            'ad_type' => $this->ad_type,
            'media_url' => $this->media_url,
            'placement' => $this->placement,
            'start_date' => $this->start_date,
            'expiration_date' => $this->expiration_date,
            'created_by' => $this->created_by,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'slideshow_timer' => $this->slideshow_timer ?? 5000,
            'is_slideshow' => $this->is_slideshow ?? false,

            'creator' => $this->whenLoaded('createdBy', function () {
                return [
                    'id' => $this->createdBy->id,
                    'name' => $this->createdBy->name,
                    'email' => $this->createdBy->email,
                ];
            }),

            'media' => $this->whenLoaded('media', function () {
                return $this->media->map(function ($item) {
                    return [
                        'id' => $item->id,
                        'url' => asset('storage/'.$item->url),
                        'image_url' => $item->url,
                        'media_type' => $item->media_type,
                        'caption' => $item->caption,
                        'sort_order' => $item->sort_order,
                    ];
                });
            }),

            'has_multiple_media' => $this->whenLoaded('media', function () {
                return $this->media->count() > 1;
            }),

            'media_count' => $this->whenLoaded('media', function () {
                return $this->media->count();
            }),

            'impression_count' => $this->when($this->relationLoaded('impressions'), function () {
                return $this->impressions->count();
            }),

            'unique_impression_count' => $this->when($this->relationLoaded('impressions'), function () {
                return $this->impressions->where('is_unique', true)->count();
            }),

            'slideshow_enabled' => ($this->is_slideshow ?? false) && ($this->relationLoaded('media') ? $this->media->count() > 1 : false),

            'slideshow_duration_seconds' => ($this->slideshow_timer ?? 5000) / 1000,
        ];
    }
}
