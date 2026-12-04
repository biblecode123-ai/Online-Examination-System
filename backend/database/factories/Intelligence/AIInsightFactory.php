<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\AIInsight;
use App\Models\Intelligence\Competitor;
use Illuminate\Database\Eloquent\Factories\Factory;

class AIInsightFactory extends Factory
{
    protected $model = AIInsight::class;

    public function definition(): array
    {
        return [
            'competitor_id' => Competitor::factory(),
            'insight' => $this->faker->paragraph(),
            'category' => $this->faker->randomElement(['Market Trend', 'Competitor Move', 'Product Launch', 'Pricing Change', 'General']),
            'confidence_score' => $this->faker->randomFloat(2, 0.5, 1.0),
            'source' => $this->faker->randomElement(['AI Engine', 'External Engine', 'Manual']),
        ];
    }
}
