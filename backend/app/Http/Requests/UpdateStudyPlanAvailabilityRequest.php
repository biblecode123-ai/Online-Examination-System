<?php

namespace App\Http\Requests;

use App\Models\StudyPlanAvailability;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStudyPlanAvailabilityRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'day_of_week' => 'sometimes|integer|min:0|max:6',
            'start_time' => 'sometimes|date_format:H:i',
            'end_time' => 'sometimes|date_format:H:i|after:start_time',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $availabilityId = $this->route('id');
            $availability = \App\Models\StudyPlanAvailability::findOrFail($availabilityId);
            $studyPlanId = $availability->study_plan_id;
            $dayOfWeek = $this->input('day_of_week', $availability->day_of_week);
            $startTime = $this->input('start_time', $availability->start_time);
            $endTime = $this->input('end_time', $availability->end_time);

            $exists = \App\Models\StudyPlanAvailability::where('study_plan_id', $studyPlanId)
                ->where('day_of_week', $dayOfWeek)
                ->where('id', '!=', $availabilityId)
                ->where(function ($query) use ($startTime, $endTime) {
                    $query->where(function ($q) use ($startTime, $endTime) {
                        $q->where('start_time', '<', $endTime)
                          ->where('end_time', '>', $startTime);
                    });
                })->exists();

            if ($exists) {
                $validator->errors()->add('day_of_week', 'The availability period overlaps with an existing period.');
            }
        });
    }
}
