<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UniversityResource extends JsonResource
{
    // No type hints on $request / no `: array` return type — the parent
    // JsonResource::toArray($request) declares neither, and adding them is a
    // fatal "must be compatible with" error on PHP 8+. This exact bug turned
    // /api/v1/universities into a 500 (FatalError) once the DB errors were
    // fixed.
    public function toArray($request)
    {
        $campuses = $this->whenLoaded('campuses');
        $travelRoute = $this->whenLoaded('travelRoute');
        $socialMedia = $this->whenLoaded('socialMediaHandles');
        $gallery = $this->whenLoaded('gallery');

        $avgRating = $this->reviews_avg_rating;
        $reviewsCount = $this->reviews_count;

        return [
            'id' => $this->id,
            'name' => $this->name_en ?? $this->name_am ?? '',
            'name_en' => $this->name_en,
            'name_am' => $this->name_am,
            'slug' => $this->slug,
            'short_name' => $this->short_name,
            'description' => $this->description,
            'history' => $this->history,
            'mission' => $this->mission,
            'vision' => $this->vision,
            'logo' => $this->logo,
            'cover_image' => $this->cover_image,
            'city' => $this->city,
            'region' => $this->region,
            'address' => $this->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'email' => $this->email,
            'phone' => $this->phone,
            'institution_type' => $this->institution_type,
            'generation' => $this->generation,
            'distance_from_addis' => $this->distance_from_aa_km,
            'distance_from_aa_km' => $this->distance_from_aa_km,
            'established_year' => $this->established_year,
            'is_published' => $this->is_published ?? true,
            'weather_description' => $this->weather_description,
            'cafe_quality_info' => $this->cafe_quality_info,
            'restroom_condition' => $this->restroom_condition,
            'utilities_status' => $this->utilities_status,
            'cost_of_living_index' => $this->cost_of_living_index,
            'website' => $this->official_website,
            'official_website' => $this->official_website,
            'general_notes' => $this->general_notes,

            // Structured student-life mapping derived from the existing
            // profile columns — the frontend reads one `student_life` object.
            'student_life' => [
                'cost_of_living' => $this->cost_of_living_index,
                'cafeteria' => $this->cafe_quality_info,
                'environment' => $this->weather_description,
                'utilities' => $this->utilities_status,
                'restroom' => $this->restroom_condition,
                'notes' => $this->general_notes,
            ],

            'campuses' => $campuses ? UniversityCampusResource::collection($campuses) : [],
            'campuses_count' => $this->whenCounted('campuses'),
            'travel_route' => $travelRoute ? new UniversityTravelRouteResource($travelRoute) : null,
            'social_media_handles' => $socialMedia ? UniversitySocialMediaHandleResource::collection($socialMedia) : [],
            'social_media' => $socialMedia ? UniversitySocialMediaHandleResource::collection($socialMedia) : null,

            // Gallery — only present when eager loaded (detail endpoint).
            'gallery' => $gallery ? UniversityGalleryResource::collection($gallery) : [],

            // Review aggregation — null (not 0) when no reviews exist, so the
            // frontend can distinguish "no rating" from a verified zero.
            'reviews_count' => $reviewsCount,
            'reviews_avg_rating' => $avgRating,
            'average_rating' => $avgRating,
            'total_reviews' => $reviewsCount,

            // Statistics — reliable aggregates only. `users` must be counted
            // by the controller (withCount('users')) to appear here.
            'statistics' => [
                'students_on_ofijan' => $this->whenCounted('users'),
                'campuses_count' => $this->whenCounted('campuses'),
                'reviews_count' => $reviewsCount,
                'average_rating' => $avgRating,
                'established_year' => $this->established_year,
                'generation' => $this->generation,
                'distance_from_addis' => $this->distance_from_aa_km,
            ],

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
