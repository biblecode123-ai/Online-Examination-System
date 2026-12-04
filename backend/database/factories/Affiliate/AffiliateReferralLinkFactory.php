<?php

namespace Database\Factories\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\Affiliate\AffiliateReferralLink;
use Illuminate\Database\Eloquent\Factories\Factory;

class AffiliateReferralLinkFactory extends Factory
{
    protected $model = AffiliateReferralLink::class;

    public function definition(): array
    {
        return [
            'promoter_id' => AffiliatePromoter::factory(),
            'code' => strtoupper($this->faker->bothify('??####')),
            'url' => $this->faker->url() . '?ref=' . $this->faker->word(),
            'campaign' => $this->faker->optional()->word(),
            'utm_source' => $this->faker->optional()->word(),
            'utm_medium' => $this->faker->optional()->randomElement(['banner', 'social', 'email']),
            'utm_campaign' => $this->faker->optional()->word(),
            'is_active' => true,
            'click_count' => 0,
            'created_by' => 1,
        ];
    }
}
