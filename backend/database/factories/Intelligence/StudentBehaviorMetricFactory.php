<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\StudentBehaviorMetric;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudentBehaviorMetricFactory extends Factory
{
    protected $model = StudentBehaviorMetric::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'metric_name' => $this->faker->randomElement(['study_time', 'quiz_attempts', 'questions_answered', 'login_frequency']),
            'value' => $this->faker->randomFloat(2, 0, 1000),
        ];
    }
}
