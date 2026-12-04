<?php

namespace Database\Factories;

use App\Models\StudyPlan;
use App\Models\StudyPlanTarget;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudyPlanTaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'study_plan_id'        => StudyPlan::factory(),
            'study_plan_target_id' => StudyPlanTarget::factory(),
            'title'                => 'Study ' . $this->faker->words(3, true),
            'description'          => $this->faker->sentence(),
            'scheduled_date'       => $this->faker->dateTimeBetween('now', '+30 days')->format('Y-m-d'),
            'start_time'           => '08:00:00',
            'end_time'             => '10:00:00',
            'status'               => 'pending',
            'order'                => 1,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn () => ['status' => 'completed']);
    }

    public function skipped(): static
    {
        return $this->state(fn () => ['status' => 'skipped']);
    }
}
