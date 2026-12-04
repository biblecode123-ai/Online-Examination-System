<?php

namespace App\Http\Requests\V1\Affiliate;

use Illuminate\Foundation\Http\FormRequest;

class StoreWithdrawalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authenticated promoters
    }

    public function rules(): array
    {
        return [
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'required|in:telebirr,bank,cbe,manual',
            'payment_details' => 'nullable|array',
            'notes' => 'nullable|string|max:500',
        ];
    }
}
