<?php

namespace App\Http\Requests\V1\Subscription;

use Illuminate\Foundation\Http\FormRequest;

class MakePremiumRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'duration_days' => 'required|integer|min:1',
        ];
    }
}
