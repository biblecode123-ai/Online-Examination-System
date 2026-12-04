<?php

namespace Database\Factories;

use App\Models\StudyPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudyPlanAvailabilityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'study_plan_id' => StudyPlan::factory(),
            'day_of_week' => $this->faker->numberBetween(0, 6),
            'start_time' => '08:00:00',
            'end_time' => '10:00:00',
        ];
    }
}
