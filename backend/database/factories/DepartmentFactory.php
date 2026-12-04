<?php

namespace Database\Factories;

use App\Models\College;
use App\Models\Department;
use Illuminate\Database\Eloquent\Factories\Factory;

class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->words(2, true) . ' Department',
            'abbreviation' => $this->faker->unique()->lexify('???'),
            'college_id' => College::factory(),
        ];
    }
}
