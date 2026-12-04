<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\CompetitorFeature;
use App\Models\Intelligence\Competitor;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompetitorFeatureFactory extends Factory
{
    protected $model = CompetitorFeature::class;

    public function definition(): array
    {
        return [
            'competitor_id' => Competitor::factory(),
            'name' => $this->faker->sentence(3),
            'description' => $this->faker->paragraph(),
        ];
    }
}
