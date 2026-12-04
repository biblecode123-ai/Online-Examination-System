<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class StudyPlanFactory extends Factory
{
    public function definition(): array
    {
        $purposes = ['exit_exam', 'entrance_exam', 'final_exam', 'mid_exam', 'other'];
        return [
            'student_id' => User::factory(),
            'purpose' => $this->faker->randomElement($purposes),
            'department_id' => Department::factory(),
            'stream' => $this->faker->word(),
            'exam_date' => $this->faker->date(),
            'status' => 'active',
        ];
    }
}
