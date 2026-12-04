<?php

namespace App\Http\Requests\V1\Affiliate;

use Illuminate\Foundation\Http\FormRequest;

class StorePromoterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'user_id' => 'required|integer|exists:users,id|unique:affiliate_promoters,user_id',
            'status' => 'sometimes|in:pending,active,suspended',
            'payment_email' => 'nullable|email|max:255',
            'payment_phone' => 'nullable|string|max:20',
            'payment_method' => 'nullable|in:bank,cbe,telebirr,manual',
            'notes' => 'nullable|string|max:1000',
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.unique' => 'This user is already a promoter.',
            'user_id.exists' => 'The specified user does not exist.',
        ];
    }
}
