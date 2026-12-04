<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\CompetitorSocialAccount;
use App\Models\Intelligence\SocialMetric;
use Illuminate\Database\Eloquent\Factories\Factory;

class SocialMetricFactory extends Factory
{
    protected $model = SocialMetric::class;

    public function definition(): array
    {
        return [
            'account_id' => CompetitorSocialAccount::factory(),
            'competitor_id' => null,
            'platform' => $this->faker->randomElement(['Telegram', 'Facebook', 'Twitter']),
            'followers_count' => $this->faker->numberBetween(100, 50000),
            'engagement_rate' => $this->faker->randomFloat(4, 0.1, 10),
            'recorded_at' => $this->faker->dateTimeBetween('-3 months'),
        ];
    }
}
