<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\StudyPlan;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudyPlanTargetFactory extends Factory
{
    public function definition(): array
    {
        return [
            'study_plan_id' => StudyPlan::factory(),
            'target_type' => 'course',
            'course_id' => Course::factory(),
        ];
    }
}
