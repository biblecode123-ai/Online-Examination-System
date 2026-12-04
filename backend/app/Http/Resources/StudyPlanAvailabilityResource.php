<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StudyPlanAvailabilityResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id'           => $this->id,
            'study_plan_id'=> $this->study_plan_id,
            'day_of_week'  => $this->day_of_week,
            'start_time'   => $this->start_time,
            'end_time'     => $this->end_time,
            'created_at'   => $this->created_at ? $this->created_at->toIso8601String() : null,
            'updated_at'   => $this->updated_at ? $this->updated_at->toIso8601String() : null,
        ];
    }
}
