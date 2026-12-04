<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\Competitor;
use App\Models\Intelligence\CompetitorCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class CompetitorFactory extends Factory
{
    protected $model = Competitor::class;

    public function definition(): array
    {
        $name = $this->faker->unique()->company();
        return [
            'category_id' => CompetitorCategory::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'description' => $this->faker->paragraph(),
            'website' => $this->faker->url(),
            'country' => $this->faker->country(),
            'city' => $this->faker->city(),
            'founded_year' => $this->faker->numberBetween(2010, 2026),
            'target_market' => $this->faker->randomElement(['Students', 'Professionals', 'Enterprise', 'Schools']),
            'business_model' => $this->faker->randomElement(['B2B', 'B2C', 'B2B2C', 'Freemium']),
            'company_size' => $this->faker->randomElement(['1-10', '11-50', '51-200', '201-1000', '1000+']),
            'threat_score' => $this->faker->randomFloat(2, 0, 100),
            'threat_level' => $this->faker->randomElement(['LOW', 'MEDIUM', 'HIGH', 'CRITICAL']),
            'status' => 'ACTIVE',
        ];
    }
}
