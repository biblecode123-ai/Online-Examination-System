<?php

namespace App\Http\Requests\V1\Department;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'college_id' => 'sometimes|required|exists:colleges,id',
            'name' => 'sometimes|required|string|max:255',
            'exam_category_id' => 'nullable|exists:exam_categories,id',
        ];
    }
}
