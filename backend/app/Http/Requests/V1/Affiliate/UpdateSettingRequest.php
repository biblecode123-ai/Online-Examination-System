<?php

namespace App\Http\Requests\V1\Affiliate;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole('admin') ?? false;
    }

    public function rules(): array
    {
        return [
            'key' => 'sometimes|string|max:100',
            'value' => 'required|string',
            'type' => 'sometimes|in:string,integer,float,boolean,json',
            'group' => 'sometimes|string|max:50',
            'description' => 'nullable|string|max:500',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
