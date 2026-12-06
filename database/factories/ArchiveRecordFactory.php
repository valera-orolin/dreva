<?php

namespace Database\Factories;

use App\Models\ArchiveRecord;
use App\Models\MetricBook;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ArchiveRecord> */
class ArchiveRecordFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['metric_book_id' => MetricBook::factory(), 'record_kind' => 'BirthBaptism', 'texts' => ['transcription' => 'Тэставы акт '.fake()->uuid()], 'dates' => []];
    }
}
