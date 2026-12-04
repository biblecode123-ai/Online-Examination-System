<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreUniversityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        // When the request is multipart (has file uploads), logo and cover_image
        // arrive as UploadedFile instances instead of URL strings. We accept both
        // by using 'nullable' without a type constraint here and validating the
        // actual type in the controller.
        $hasFile = $this->hasFile('logo') || $this->hasFile('cover_image') || $this->hasFile('gallery');

        return [
            'name_en' => 'required|string|max:255|unique:universities,name_en',
            'name_am' => 'nullable|string|max:255|unique:universities,name_am',
            'slug' => 'nullable|string|max:255|unique:universities,slug',
            'short_name' => 'nullable|string|max:100',
            'institution_type' => 'nullable|in:Public,Private',
            'generation' => 'nullable|integer|min:1',
            'distance_from_aa_km' => 'nullable|numeric|min:0',
            'established_year' => 'nullable|integer|min:1800|max:2100',
            // Accept URL string OR uploaded file for logo/cover_image
            'logo' => 'nullable',
            'cover_image' => 'nullable',
            // Gallery — array of image files (optional)
            'gallery' => 'nullable|array',
            'gallery.*' => 'file|image|mimes:jpeg,png,webp,gif|max:5120',
            'city' => 'nullable|string|max:255',
            'region' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'email' => 'nullable|email|max:255',
            'phone' => 'nullable|string|max:50',
            'phone_alternative' => 'nullable|string|max:50',
            'description' => 'nullable|string|max:10000',
            'history' => 'nullable|string|max:10000',
            'mission' => 'nullable|string|max:10000',
            'vision' => 'nullable|string|max:10000',
            'weather_description' => 'nullable|string|max:5000',
            'cafe_quality_info' => 'nullable|string|max:5000',
            'restroom_condition' => 'nullable|string|max:5000',
            'utilities_status' => 'nullable|string|max:5000',
            'cost_of_living_index' => 'nullable|in:Low,Medium,High',
            'official_website' => 'nullable|url|max:255',
            'general_notes' => 'nullable|string|max:5000',
            'is_published' => 'nullable|boolean',
        ];
    }
}
