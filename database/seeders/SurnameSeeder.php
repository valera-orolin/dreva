<?php

namespace Database\Seeders;

use App\Models\Surname;
use Illuminate\Database\Seeder;

class SurnameSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->isProduction()) {
            Surname::factory()->count(20)->create();
        }
    }
}
