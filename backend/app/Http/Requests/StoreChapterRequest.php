<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreChapterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'course_id' => 'required|integer|exists:courses,id',
            'name' => 'required|string|max:255',
            'order_index' => 'nullable|integer|min:0',
            'description' => 'nullable|string',
            'learning_objectives' => 'nullable|array',
            'is_active' => 'boolean',
        ];
    }
}
