<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\CrawlResult;
use App\Models\Intelligence\CrawlerSource;
use Illuminate\Database\Eloquent\Factories\Factory;

class CrawlResultFactory extends Factory
{
    protected $model = CrawlResult::class;

    public function definition(): array
    {
        return [
            'source_id' => CrawlerSource::factory(),
            'data' => ['pages_crawled' => $this->faker->numberBetween(10, 500), 'errors' => $this->faker->numberBetween(0, 5)],
            'crawled_at' => $this->faker->dateTimeBetween('-1 week'),
        ];
    }
}
