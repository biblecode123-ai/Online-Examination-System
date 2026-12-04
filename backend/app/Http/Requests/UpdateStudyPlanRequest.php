<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateStudyPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'department_id' => ['sometimes', 'exists:departments,id'],
            'purpose' => ['sometimes', 'string', 'in:exit_exam,entrance_exam,final_exam,mid_exam,other'],
            'stream' => ['nullable', 'string', 'max:255'],
            'exam_date' => ['nullable', 'date'],
            'status' => ['sometimes', 'string', 'in:active,completed,cancelled'],
            
            'availabilities' => ['nullable', 'array'],
            'availabilities.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'availabilities.*.start_time' => ['required', 'date_format:H:i'],
            'availabilities.*.end_time' => ['required', 'date_format:H:i', 'after:availabilities.*.start_time'],
            
            'targets' => ['nullable', 'array'],
            'targets.*.target_type' => ['required', 'string', 'in:course,chapter,topic'],
            'targets.*.course_id' => ['nullable', 'exists:courses,id'],
            'targets.*.chapter_id' => ['nullable', 'exists:chapters,id'],
            'targets.*.topic_id' => ['nullable', 'exists:topics,id'],
            'targets.*.sub_topic_id' => ['nullable', 'exists:topics,id'],
        ];
    }
}
