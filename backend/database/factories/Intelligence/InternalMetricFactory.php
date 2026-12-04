<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\InternalMetric;
use Illuminate\Database\Eloquent\Factories\Factory;

class InternalMetricFactory extends Factory
{
    protected $model = InternalMetric::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->randomElement(['page_load_time', 'api_response_time', 'error_rate', 'uptime']),
            'value' => $this->faker->randomFloat(2, 0, 100),
            'recorded_at' => $this->faker->dateTimeBetween('-1 week'),
        ];
    }
}
