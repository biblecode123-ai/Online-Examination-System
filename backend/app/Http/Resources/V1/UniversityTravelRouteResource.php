<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UniversityTravelRouteResource extends JsonResource
{
    // No type hints / return type — parent JsonResource::toArray($request) has
    // neither; this exact mismatch is a PHP 8 fatal "must be compatible with" error.
    public function toArray($request)
    {
        return [
            'id' => $this->id,
            'university_id' => $this->university_id,
            'distance_from_addis' => $this->university?->distance_from_aa_km,
            'travel_time' => $this->estimated_duration,
            'transportation_types' => $this->primary_transport,
            'primary_transport' => $this->primary_transport,
            'aa_departure_terminal' => $this->aa_departure_terminal,
            'major_transit_cities' => $this->major_transit_cities,
            'estimated_cost' => $this->estimated_cost,
            'best_travel_option' => $this->best_travel_option ?? $this->primary_transport,
            'travel_tips' => $this->travel_tips,
            'travel_time_text' => $this->estimated_duration,
        ];
    }
}
