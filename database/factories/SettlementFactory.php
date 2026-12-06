<?php

namespace Database\Factories;

use App\Models\Parish;
use App\Models\Settlement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Settlement> */
class SettlementFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['parish_id' => Parish::factory(), 'name_be' => 'Тэставая вёска', 'alternative_names' => []];
    }
}
