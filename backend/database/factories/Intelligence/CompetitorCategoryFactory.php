<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\CompetitorCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class CompetitorCategoryFactory extends Factory
{
    protected $model = CompetitorCategory::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->words(2, true);
        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $this->faker->sentence(),
        ];
    }
}
