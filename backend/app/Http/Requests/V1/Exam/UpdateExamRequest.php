<?php

namespace App\Http\Requests\V1\Exam;

use Illuminate\Foundation\Http\FormRequest;

class UpdateExamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'exam_title' => 'sometimes|required|string|max:255',
            'academic_year' => 'sometimes|nullable|string|max:255',
            'description' => 'nullable|string',
            'password' => 'sometimes|nullable|string|max:255',
            'total_time' => 'sometimes|required|integer|min:1',
            'passing_percentage' => 'sometimes|nullable|integer|min:0|max:100',
            'category_id' => 'sometimes|required|exists:exam_categories,id',
            'department_id' => 'sometimes|nullable|exists:departments,id',
            'course_id' => 'nullable|exists:courses,id',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
