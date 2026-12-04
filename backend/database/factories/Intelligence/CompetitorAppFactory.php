<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorApp;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompetitorAppFactory extends Factory
{
    protected $model = CompetitorApp::class;

    public function definition(): array
    {
        return [
            'competitor_id' => Competitor::factory(),
            'name' => $this->faker->company(),
            'app_store_url' => $this->faker->url(),
            'play_store_url' => $this->faker->url(),
        ];
    }
}
