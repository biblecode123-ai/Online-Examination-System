<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UniversitySocialMediaHandleResource extends JsonResource
{
    // No type hints / return type — parent JsonResource::toArray($request) has
    // neither; this exact mismatch is a PHP 8 fatal "must be compatible with" error.
    public function toArray($request)
    {
        $key = strtolower($this->platform_name ?? '');

        return [
            'id' => $this->id,
            'university_id' => $this->university_id,
            'platform_name' => $this->platform_name,
            'platform_key' => $key,
            'handle_url' => $this->handle_url,
            'url' => $this->handle_url,
        ];
    }
}
