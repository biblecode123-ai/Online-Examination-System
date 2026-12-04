<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreStudyPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // Authorize all authenticated users for now
    }

    public function rules(): array
    {
        $rules = [
            'department_id' => ['required', 'exists:departments,id'],
            'purpose' => ['required', 'string', 'in:exit_exam,entrance_exam,final_exam,mid_exam,other'],
            'exam_date' => ['nullable', 'date'],
            'availabilities' => ['nullable', 'array'],
            'availabilities.*.day_of_week' => ['required', 'integer', 'between:0,6'],
            'availabilities.*.start_time' => ['required', 'date_format:H:i'],
            'availabilities.*.end_time' => ['required', 'date_format:H:i', 'after:availabilities.*.start_time'],
            'targets' => ['nullable', 'array'],
            'targets.*.target_type' => ['required', 'string', 'in:course,chapter,topic'],
            'targets.*.course_id' => ['nullable', 'exists:courses,id'],
            'targets.*.chapter_id' => ['nullable', 'exists:chapters,id'],
            'targets.*.topic_id' => ['nullable', 'exists:topics,id'],
            'targets.*.sub_topic_id' => ['nullable', 'exists:sub_topics,id'],
        ];

        // Conditional rules based on purpose
        if ($this->input('purpose') === 'entrance_exam') {
            $rules['stream'] = ['required', 'string', 'max:255'];
        } else {
            $rules['stream'] = ['nullable', 'string', 'max:255'];
        }

        // If purpose is final_exam/mid_exam/other, targets are allowed (and maybe required, but we'll leave them as optional array for flexibility).
        // If purpose is exit_exam, we could ignore targets and fetch from blueprint.

        return $rules;
    }
}
