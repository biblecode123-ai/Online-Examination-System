<?php

namespace App\Http\Requests\V1\Affiliate;

use Illuminate\Foundation\Http\FormRequest;

class StoreReferralLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Promoters create their own links
    }

    public function rules(): array
    {
        return [
            'campaign' => 'nullable|string|max:255',
            'utm_source' => 'nullable|string|max:255',
            'utm_medium' => 'nullable|string|max:255',
            'utm_campaign' => 'nullable|string|max:255',
            'utm_term' => 'nullable|string|max:255',
            'utm_content' => 'nullable|string|max:255',
        ];
    }
}
