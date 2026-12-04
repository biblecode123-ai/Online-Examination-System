<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\DigitalChannel;
use Illuminate\Database\Eloquent\Factories\Factory;

class DigitalChannelFactory extends Factory
{
    protected $model = DigitalChannel::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->randomElement(['Telegram', 'Facebook', 'Twitter', 'LinkedIn', 'YouTube', 'Instagram']),
            'type' => $this->faker->randomElement(['social_media', 'messaging', 'video']),
            'base_url' => $this->faker->url(),
            'description' => $this->faker->sentence(),
        ];
    }
}
