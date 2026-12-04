<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\CompetitorFeature;
use App\Models\Intelligence\FeatureChange;
use Illuminate\Database\Eloquent\Factories\Factory;

class FeatureChangeFactory extends Factory
{
    protected $model = FeatureChange::class;

    public function definition(): array
    {
        return [
            'feature_id' => CompetitorFeature::factory(),
            'change_type' => $this->faker->randomElement(['added', 'removed', 'modified', 'deprecated']),
            'description' => $this->faker->sentence(),
            'change_date' => $this->faker->dateTimeBetween('-6 months'),
        ];
    }
}
