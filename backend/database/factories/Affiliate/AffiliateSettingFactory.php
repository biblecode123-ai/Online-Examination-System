<?php

namespace Database\Factories\Affiliate;

use App\Models\Affiliate\AffiliateSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

class AffiliateSettingFactory extends Factory
{
    protected $model = AffiliateSetting::class;

    public function definition(): array
    {
        return [
            'key' => $this->faker->unique()->word(),
            'value' => $this->faker->word(),
            'type' => 'string',
            'description' => $this->faker->sentence(),
            'is_active' => true,
            'created_by' => 1,
        ];
    }

    public function rpm(): static
    {
        return $this->state(fn (array $attrs) => [
            'key' => 'rpm',
            'value' => '2.50',
            'type' => 'float',
            'description' => 'Revenue Per Mille (per 1000 page views)',
        ]);
    }

    public function premiumCommissionRate(): static
    {
        return $this->state(fn (array $attrs) => [
            'key' => 'premium_commission_rate',
            'value' => '10',
            'type' => 'float',
            'description' => 'Commission rate for premium subscriptions (%)',
        ]);
    }

    public function adCommissionRate(): static
    {
        return $this->state(fn (array $attrs) => [
            'key' => 'ad_commission_rate',
            'value' => '50',
            'type' => 'float',
            'description' => 'Commission rate for ad revenue (%)',
        ]);
    }
}
