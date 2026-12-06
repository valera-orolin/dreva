<?php

namespace Database\Factories;

use App\Models\Parish;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Parish> */
class ParishFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name_be' => 'Тэставая парафія '.fake()->unique()->numberBetween(1, 999999), 'alternative_names' => []];
    }
}
