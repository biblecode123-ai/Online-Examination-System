<?php

namespace App\Http\Requests\V1\Affiliate;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePromoterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'payment_email' => 'nullable|email|max:255',
            'payment_phone' => 'nullable|string|max:20',
            'payment_method' => 'nullable|in:bank,cbe,telebirr,manual',
            'payment_details' => 'nullable|array',
            'notes' => 'nullable|string|max:1000',
        ];
    }
}
