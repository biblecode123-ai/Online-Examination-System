<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorContent;
use Illuminate\Database\Eloquent\Factories\Factory;

class CompetitorContentFactory extends Factory
{
    protected $model = CompetitorContent::class;

    public function definition(): array
    {
        return [
            'competitor_id' => Competitor::factory(),
            'title' => $this->faker->sentence(),
            'url' => $this->faker->url(),
            'type' => $this->faker->randomElement(['blog', 'video', 'social_post', 'whitepaper']),
        ];
    }
}
