<?php

namespace Database\Factories;

use App\Models\Exam;
use App\Models\Topic;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Question>
 */
class QuestionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'topic_id'      => Topic::factory(),
            'question_text' => fake()->sentence(6),
            'question_type' => 'multiple_choice',
            'approved'      => true,
            'points'        => 1,
            'created_by'    => User::factory(),
        ];
    }
}
