<?php

namespace Database\Factories;

use App\Models\MetricBook;
use App\Models\Parish;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<MetricBook> */
class MetricBookFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['parish_id' => Parish::factory(), 'year' => fake()->numberBetween(1700, 1950)];
    }
}
