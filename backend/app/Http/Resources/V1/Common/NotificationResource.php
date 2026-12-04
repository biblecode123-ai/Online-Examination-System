<?php

namespace App\Http\Resources\V1\Common;

use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'message' => $this->message,
            'type' => $this->type,
            'is_read' => $this->is_read,
            'data' => $this->data,
            'created_at' => $this->created_at,
            'time_ago' => $this->created_at ? $this->created_at->diffForHumans() : null,
        ];
    }
}
