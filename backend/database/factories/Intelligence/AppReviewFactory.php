<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\AppReview;
use App\Models\Intelligence\CompetitorApp;
use Illuminate\Database\Eloquent\Factories\Factory;

class AppReviewFactory extends Factory
{
    protected $model = AppReview::class;

    public function definition(): array
    {
        return [
            'app_id' => CompetitorApp::factory(),
            'rating' => $this->faker->numberBetween(1, 5),
            'comment' => $this->faker->paragraph(),
            'reviewer_name' => $this->faker->name(),
            'review_date' => $this->faker->dateTimeBetween('-1 year'),
        ];
    }
}
