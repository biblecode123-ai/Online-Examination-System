<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorSocialAccount;
use App\Models\Intelligence\DigitalChannel;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompetitorSocialAccountFactory extends Factory
{
    protected $model = CompetitorSocialAccount::class;

    public function definition(): array
    {
        return [
            'competitor_id' => Competitor::factory(),
            'channel_id' => DigitalChannel::factory(),
            'username' => $this->faker->userName(),
            'account_name' => $this->faker->company(),
            'url' => $this->faker->url(),
            'followers' => $this->faker->numberBetween(100, 100000),
            'following' => $this->faker->numberBetween(10, 5000),
            'verified' => $this->faker->boolean(20),
            'status' => 'active',
        ];
    }
}
