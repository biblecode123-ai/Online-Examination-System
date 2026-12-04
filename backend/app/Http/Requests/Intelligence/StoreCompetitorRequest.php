<?php

namespace App\Http\Requests\Intelligence;

use Illuminate\Foundation\Http\FormRequest;

class StoreCompetitorRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'website' => 'nullable|url',
            'market_share' => 'nullable|numeric',
        ];
    }
}
