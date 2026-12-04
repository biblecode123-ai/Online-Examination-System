<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\CompetitorContent;
use App\Models\Intelligence\ContentTopic;
use Illuminate\Database\Eloquent\Factories\Factory;

class ContentTopicFactory extends Factory
{
    protected $model = ContentTopic::class;

    public function definition(): array
    {
        return [
            'content_id' => CompetitorContent::factory(),
            'name' => $this->faker->word(),
        ];
    }
}
