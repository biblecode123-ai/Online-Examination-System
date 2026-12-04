<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompetitorProductFactory extends Factory
{
    protected $model = CompetitorProduct::class;

    public function definition(): array
    {
        return [
            'competitor_id' => Competitor::factory(),
            'name' => $this->faker->word(),
            'description' => $this->faker->paragraph(),
            'price' => $this->faker->randomFloat(2, 0, 1000),
        ];
    }
}
