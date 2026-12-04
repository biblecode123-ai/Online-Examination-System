<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCourseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'code' => 'nullable|string|max:20',
            'name' => 'sometimes|required|string|max:255',
            'credit_hours' => 'nullable|integer|min:1|max:20',
            'year_level' => 'nullable|integer|min:1|max:6',
            'semester' => 'nullable|integer|min:1|max:3',
            'description' => 'nullable|string',
            'learning_objectives' => 'nullable|array',
            'is_active' => 'boolean',
        ];
    }
}
