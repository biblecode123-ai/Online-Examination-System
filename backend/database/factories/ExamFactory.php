<?php

namespace Database\Factories;

use App\Models\ExamCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Exam>
 */
class ExamFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'exam_title' => fake()->sentence(3),
            'category_id' => ExamCategory::factory(),
            'total_time' => 60,
            'created_by' => User::factory(),
        ];
    }
}
