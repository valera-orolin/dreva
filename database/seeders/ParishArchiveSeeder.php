<?php

namespace Database\Seeders;

use App\Actions\SaveArchiveRecord;
use App\Models\MetricBook;
use App\Models\Parish;
use Illuminate\Database\Seeder;

class ParishArchiveSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new \LogicException('Archive test fixtures are only available locally or in testing.');
        }

        $parish = Parish::factory()->create(['name_be' => 'ТЭСТ: даследчая парафія']);
        for ($index = 1; $index <= 12; $index++) {
            Parish::factory()->create([
                'name_be' => $index <= 2 ? 'ТЭСТ: аднайменная парафія' : 'ТЭСТ: парафія '.$index,
                'confessions' => [['confession' => $index === 1 ? 'Праваслаўе' : 'Каталіцызм', 'from_year' => null]],
                'alternative_names' => [['name' => 'Synthetic parish '.$index, 'language' => 'en']],
                'note' => 'ТЭСТ: умоўны раён '.$index,
            ]);
        }
        for ($year = 1840; $year <= 1899; $year++) {
            MetricBook::factory()->create(['parish_id' => $parish->id, 'year' => $year]);
        }
        $book = $parish->books()->where('year', 1843)->firstOrFail();

        foreach (['BirthBaptism', 'Marriage', 'DeathBurial'] as $kind) {
            app(SaveArchiveRecord::class)->handle([
                'metric_book_id' => $book->id,
                'record_kind' => $kind,
                'texts' => ['transcription' => 'ТЭСТ: поўны акт '.$kind],
                'dates' => [],
                'citation' => null,
                'confirm_duplicate' => true,
            ]);
        }
    }
}
