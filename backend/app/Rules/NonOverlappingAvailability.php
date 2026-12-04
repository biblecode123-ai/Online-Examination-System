<?php

namespace App\Rules;

use Illuminate\Contracts\Validation\Rule;
use App\Models\StudyPlanAvailability;

class NonOverlappingAvailability implements Rule
{
    /**
     * The study plan ID to check against.
     */
    protected $studyPlanId;

    /**
     * Create a new rule instance.
     *
     * @param  int  $studyPlanId
     * @return void
     */
    public function __construct($studyPlanId)
    {
        $this->studyPlanId = $studyPlanId;
    }

    /**
     * Determine if the validation rule passes.
     *
     * @param  string  $attribute
     * @param  mixed   $value  The availability array for a single entry.
     * @return bool
     */
    public function passes($attribute, $value)
    {
        // Ensure required keys exist
        if (!isset($value['day_of_week'], $value['start_time'], $value['end_time'])) {
            return false;
        }

        // Check overlap with existing records in DB for the same study plan and day.
        $overlap = StudyPlanAvailability::where('study_plan_id', $this->studyPlanId)
            ->where('day_of_week', $value['day_of_week'])
            ->where(function ($query) use ($value) {
                $query->where(function ($q) use ($value) {
                    $q->where('start_time', '<', $value['end_time'])
                      ->where('end_time', '>', $value['start_time']);
                });
            })->exists();

        return !$overlap;
    }

    /**
     * Get the validation error message.
     *
     * @return string
     */
    public function message()
    {
        return 'The availability period overlaps with an existing period.';
    }
}
