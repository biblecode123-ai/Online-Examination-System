<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\IntelligenceAlert;
use Illuminate\Database\Eloquent\Factories\Factory;

class IntelligenceAlertFactory extends Factory
{
    protected $model = IntelligenceAlert::class;

    public function definition(): array
    {
        return [
            'message' => $this->faker->sentence(),
            'severity' => $this->faker->randomElement(['low', 'medium', 'high', 'critical']),
            'category' => $this->faker->randomElement(['competitor', 'market', 'pricing', 'product']),
            'is_read' => $this->faker->boolean(20),
        ];
    }
}
