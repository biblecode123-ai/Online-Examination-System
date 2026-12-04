<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\CrawlerSource;
use Illuminate\Database\Eloquent\Factories\Factory;

class CrawlerSourceFactory extends Factory
{
    protected $model = CrawlerSource::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->company() . ' Site',
            'url' => $this->faker->url(),
            'crawl_frequency' => $this->faker->randomElement(['hourly', 'daily', 'weekly']),
            'is_active' => $this->faker->boolean(80),
        ];
    }
}
