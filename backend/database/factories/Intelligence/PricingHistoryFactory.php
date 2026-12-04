<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\CompetitorPricing;
use App\Models\Intelligence\PricingHistory;
use Illuminate\Database\Eloquent\Factories\Factory;

class PricingHistoryFactory extends Factory
{
    protected $model = PricingHistory::class;

    public function definition(): array
    {
        $oldPrice = $this->faker->randomFloat(2, 10, 5000);
        return [
            'pricing_id' => CompetitorPricing::factory(),
            'old_price' => $oldPrice,
            'new_price' => $this->faker->randomFloat(2, $oldPrice * 0.8, $oldPrice * 1.2),
            'changed_at' => $this->faker->dateTimeBetween('-6 months'),
        ];
    }
}
