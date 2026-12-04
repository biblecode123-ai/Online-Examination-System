<?php

namespace App\Http\Requests\V1\Affiliate;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConvertToPromoterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Route middleware ('role:admin') handles authorization
    }

    public function rules(): array
    {
        return [
            'user_id' => 'required|integer|exists:users,id',
            'promoter_code' => 'nullable|string|max:20|unique:promoter_profiles,promoter_code',
            'commission_rate' => 'nullable|numeric|min:0|max:100',
            'status' => 'nullable|in:active,inactive,suspended',
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => 'Please provide the user ID to convert.',
            'user_id.exists' => 'The specified user does not exist.',
            'promoter_code.unique' => 'This promoter code is already in use.',
            'commission_rate.numeric' => 'Commission rate must be a number.',
            'commission_rate.min' => 'Commission rate cannot be negative.',
            'commission_rate.max' => 'Commission rate cannot exceed 100%.',
        ];
    }
}
