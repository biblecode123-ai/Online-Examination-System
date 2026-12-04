<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorPricing;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompetitorPricingFactory extends Factory
{
    protected $model = CompetitorPricing::class;

    public function definition(): array
    {
        return [
            'competitor_id' => Competitor::factory(),
            'plan_name' => $this->faker->randomElement(['Basic', 'Pro', 'Enterprise', 'Starter', 'Premium']),
            'price' => $this->faker->randomFloat(2, 0, 10000),
            'currency' => $this->faker->randomElement(['ETB', 'USD', 'EUR']),
            'billing_cycle' => $this->faker->randomElement(['monthly', 'yearly', 'lifetime']),
        ];
    }
}
