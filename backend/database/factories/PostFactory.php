<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Post>
 */
class PostFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition()
    {
        return [
            'title' => fake()->sentence(4),
            'slug' => fake()->unique()->slug(),
            'content' => fake()->paragraphs(3, true),
            'excerpt' => fake()->paragraph(),
            'featured_image' => null,
            'author_id' => User::factory(),
            'status' => 'published',
            'seo_title' => fake()->sentence(),
            'seo_description' => fake()->sentence(),
            'seo_keywords' => fake()->words(3, true),
            'is_featured' => false,
            'published_at' => now(),
        ];
    }
}
