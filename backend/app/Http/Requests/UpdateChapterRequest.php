<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateChapterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'sometimes|required|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'learning_objectives' => 'nullable|array',
            'is_active' => 'boolean',
        ];
    }
}
