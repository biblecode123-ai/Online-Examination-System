<?php

namespace Database\Factories\Affiliate;

use App\Models\Affiliate\AffiliatePromoter;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AffiliatePromoterFactory extends Factory
{
    protected $model = AffiliatePromoter::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'referral_code' => 'OFJ-' . strtoupper(Str::random(6)),
            'status' => 'active',
            'payment_email' => $this->faker->optional()->email(),
            'payment_phone' => $this->faker->optional()->phoneNumber(),
            'payment_method' => $this->faker->randomElement(['bank', 'cbe', 'telebirr', 'manual']),
            'total_referrals' => 0,
            'total_earnings' => 0,
            'created_by' => 1,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attrs) => ['status' => 'suspended']);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attrs) => ['status' => 'inactive']);
    }
}
