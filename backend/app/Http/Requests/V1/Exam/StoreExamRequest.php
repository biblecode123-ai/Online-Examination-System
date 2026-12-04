<?php

namespace App\Http\Requests\V1\Exam;

use Illuminate\Foundation\Http\FormRequest;

class StoreExamRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'exam_title' => 'required|string|max:255',
            'academic_year' => 'nullable|string|max:255',
            'description' => 'nullable|string',
            'password' => 'nullable|string|max:255',
            'total_time' => 'required|integer|min:1',
            'passing_percentage' => 'nullable|integer|min:0|max:100',
            'category_id' => 'required|exists:exam_categories,id',
            'department_id' => 'nullable|exists:departments,id',
            'course_id' => 'nullable|exists:courses,id',
            'created_by' => 'nullable|exists:users,id',
            'is_active' => 'nullable|boolean',
        ];
    }
}
