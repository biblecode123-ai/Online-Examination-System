<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ExamAttempt>
 */
class ExamAttemptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'user_id' => User::factory(),
            'exam_id' => Exam::factory(),
            'score' => fake()->randomFloat(1, 0, 100),
            'start_time' => now()->subMinutes(fake()->numberBetween(30, 120)),
            'end_time' => now(),
            'completed_at' => now(),
            'status' => 'completed',
            'attempt_status' => 'submitted',
            'total_questions' => fake()->numberBetween(10, 50),
            'correct_answers' => fake()->numberBetween(5, 40),
            'wrong_answers' => fake()->numberBetween(0, 10),
            'skipped_answers' => fake()->numberBetween(0, 5),
            'time_taken' => fake()->numberBetween(1800, 7200),
            'time_expired' => false,
            'passed' => fake()->boolean(70), // 70% chance of passing
            'pass_mark' => 50,
            'source' => 'practice',
        ];
    }
}
