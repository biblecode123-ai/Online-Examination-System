<?php

namespace Database\Factories\Intelligence;

use App\Models\Intelligence\IntelligenceReport;
use Illuminate\Database\Eloquent\Factories\Factory;

class IntelligenceReportFactory extends Factory
{
    protected $model = IntelligenceReport::class;

    public function definition(): array
    {
        return [
            'title' => $this->faker->sentence(4),
            'summary' => $this->faker->paragraph(),
            'generated_at' => $this->faker->dateTimeBetween('-3 months'),
        ];
    }
}
