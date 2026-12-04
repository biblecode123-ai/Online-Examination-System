<?php

namespace App\Http\Requests;

use App\Models\StudyPlanAvailability;
use Illuminate\Foundation\Http\FormRequest;
use Carbon\Carbon;

class StoreStudyPlanAvailabilityRequest extends FormRequest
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
        $studyPlanId = $this->route('study_plan');
        return [
            'availabilities' => 'required|array',
            'availabilities.*' => ['required', 'array', new \App\Rules\NonOverlappingAvailability($studyPlanId)],
            'availabilities.*.day_of_week' => 'required|integer|min:0|max:6',
            'availabilities.*.start_time' => 'required|date_format:H:i',
            'availabilities.*.end_time' => 'required|date_format:H:i|after:availabilities.*.start_time',
        ];
    }

    public function withValidator($validator)
    {
        $validator->after(function ($validator) {
            $studyPlanId = $this->route('study_plan');
            $availabilities = $this->input('availabilities', []);

            // Check internal overlap
            foreach ($availabilities as $i => $availability1) {
                foreach ($availabilities as $j => $availability2) {
                    if ($i !== $j && $availability1['day_of_week'] == $availability2['day_of_week']) {
                        if ($this->isOverlapping($availability1['start_time'], $availability1['end_time'], $availability2['start_time'], $availability2['end_time'])) {
                            $validator->errors()->add("availabilities.{$i}.start_time", "The submitted availability periods overlap.");
                        }
                    }
                }
            }

            // Check database overlap
            foreach ($availabilities as $i => $availability) {
                $exists = StudyPlanAvailability::where('study_plan_id', $studyPlanId)
                    ->where('day_of_week', $availability['day_of_week'])
                    ->where(function ($query) use ($availability) {
                        $query->where(function ($q) use ($availability) {
                            $q->where('start_time', '<', $availability['end_time'])
                              ->where('end_time', '>', $availability['start_time']);
                        });
                    })->exists();

                if ($exists) {
                    $validator->errors()->add("availabilities.{$i}.start_time", "The availability period overlaps with an existing period.");
                }
            }
        });
    }

    private function isOverlapping($start1, $end1, $start2, $end2)
    {
        return ($start1 < $end2 && $end1 > $start2);
    }
}
