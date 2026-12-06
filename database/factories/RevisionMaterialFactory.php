<?php

namespace Database\Factories;

use App\Models\RevisionMaterial;
use App\Models\Settlement;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<RevisionMaterial> */
class RevisionMaterialFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['settlement_id' => Settlement::factory(), 'year' => null];
    }
}
