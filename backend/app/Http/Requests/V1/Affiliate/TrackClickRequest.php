<?php

namespace App\Http\Requests\V1\Affiliate;

use Illuminate\Foundation\Http\FormRequest;

class TrackClickRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Public endpoint for click tracking
    }

    public function rules(): array
    {
        return [
            'code' => 'required|string|max:20',
            'visitor_id' => 'nullable|string|max:255',
            'session_id' => 'nullable|string|max:255',
            'device_type' => 'nullable|string|max:50',
            'browser' => 'nullable|string|max:50',
            'browser_version' => 'nullable|string|max:50',
            'platform' => 'nullable|string|max:50',
            'country' => 'nullable|string|max:100',
            'landing_page' => 'nullable|string|max:1000',
            'referrer' => 'nullable|string|max:1000',
            'utm_source' => 'nullable|string|max:255',
            'utm_medium' => 'nullable|string|max:255',
            'utm_campaign' => 'nullable|string|max:255',
            'utm_term' => 'nullable|string|max:255',
            'utm_content' => 'nullable|string|max:255',
        ];
    }
}
