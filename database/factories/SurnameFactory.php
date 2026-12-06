<?php

namespace Database\Factories;

use App\Models\Surname;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Surname> */
class SurnameFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['name_be' => fake()->unique()->lastName().fake()->unique()->numberBetween(1, 999999), 'name_ru' => null, 'name_pl' => null, 'alternative_names' => []];
    }
}
