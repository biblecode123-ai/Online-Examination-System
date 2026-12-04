<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\DiscoveredEntity;
use Illuminate\Database\Eloquent\Factories\Factory;

class DiscoveredEntityFactory extends Factory
{
    protected $model = DiscoveredEntity::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'type' => $this->faker->randomElement(['competitor', 'partner', 'vendor', 'tool']),
        ];
    }
}
