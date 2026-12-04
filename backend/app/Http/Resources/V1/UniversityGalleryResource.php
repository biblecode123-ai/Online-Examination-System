<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UniversityGalleryResource extends JsonResource
{
    // No type hints / return type — parent JsonResource::toArray($request) has
    // neither; this exact mismatch is a PHP 8 fatal "must be compatible with" error.
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'university_id' => $this->university_id,
            'image_url' => $this->image_url,
            'caption' => $this->caption,
            'alt_text' => $this->alt_text ?: $this->caption,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}
