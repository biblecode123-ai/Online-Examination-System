<?php

namespace App\Http\Requests\V1\Affiliate;

use Illuminate\Foundation\Http\FormRequest;

class PromoterApplicationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     * Any authenticated user can apply.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'payment_email' => 'nullable|email|max:255',
            'payment_phone' => 'nullable|string|max:20',
            'payment_method' => 'nullable|in:bank,cbe,telebirr,manual',
            'payment_details' => 'nullable|array',
            'payment_details.account_name' => 'nullable|string|max:255',
            'payment_details.account_number' => 'nullable|string|max:50',
            'payment_details.bank_name' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'payment_email.email' => 'Please provide a valid email address for payment notifications.',
            'payment_method.in' => 'Payment method must be one of: bank, cbe, telebirr, or manual.',
        ];
    }
}
