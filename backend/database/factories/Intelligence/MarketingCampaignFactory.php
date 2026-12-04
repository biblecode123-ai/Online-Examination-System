<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\MarketingCampaign;
use Illuminate\Database\Eloquent\Factories\Factory;

class MarketingCampaignFactory extends Factory
{
    protected $model = MarketingCampaign::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->sentence(3),
            'start_date' => $this->faker->dateTimeBetween('-3 months'),
            'end_date' => $this->faker->dateTimeBetween('now', '+3 months'),
        ];
    }
}
