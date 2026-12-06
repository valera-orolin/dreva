<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            DB::table('parishes')->orderBy('id')->each(function (object $parish): void {
                if ($parish->confessions !== null && ! is_array(json_decode($parish->confessions, flags: JSON_THROW_ON_ERROR))) {
                    throw new RuntimeException("Malformed confessions for parish {$parish->id}");
                }
                $periods = $parish->confessions === null ? [] : json_decode($parish->confessions, true, flags: JSON_THROW_ON_ERROR);
                if (! is_array($periods) || ! array_is_list($periods)) {
                    throw new RuntimeException("Malformed confessions for parish {$parish->id}");
                }
                foreach ($periods as $period) {
                    if (! is_array($period) || ! is_string($period['confession'] ?? null) || trim($period['confession']) === '' || (isset($period['from_year']) && (! is_int($period['from_year']) || $period['from_year'] < 1 || $period['from_year'] > 9999))) {
                        throw new RuntimeException("Malformed confession period for parish {$parish->id}");
                    }
                }
                $canonical = static function (string $value): string {
                    return match (mb_strtolower(trim($value))) {
                        'праваслаўная', 'праваслаўе' => 'Праваслаўе',
                        'рымска-каталіцкая', 'каталіцкая', 'каталіцызм' => 'Каталіцызм',
                        'уніяцкая', 'уніяцтва' => 'Уніяцтва',
                        default => $value,
                    };
                };
                if ($parish->confession !== null && preg_match('/\S/u', $parish->confession) === 1) {
                    $legacy = $canonical($parish->confession);
                    if (! collect($periods)->contains(fn (array $period): bool => $canonical($period['confession']) === $legacy)) {
                        $periods[] = ['confession' => $legacy, 'from_year' => null];
                    }
                }
                DB::table('parishes')->where('id', $parish->id)->update(['confessions' => json_encode($periods, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)]);
            });
            DB::statement('ALTER TABLE metric_books DROP CONSTRAINT metric_book_values');
            DB::statement('ALTER TABLE revision_materials DROP CONSTRAINT revision_material_values');
            Schema::table('metric_books', fn (Blueprint $table) => $table->dropColumn('version'));
            Schema::table('revision_materials', fn (Blueprint $table) => $table->dropColumn('version'));
            Schema::table('parishes', fn (Blueprint $table) => $table->dropColumn('confession'));
            Schema::table('archive_records', fn (Blueprint $table) => $table->string('historical_number')->nullable());
            Schema::table('settlements', fn (Blueprint $table) => $table->index('parish_id'));
            DB::statement('ALTER TABLE metric_books ADD CONSTRAINT metric_book_values CHECK (year BETWEEN 1 AND 9999)');
            DB::statement('ALTER TABLE revision_materials ADD CONSTRAINT revision_material_values CHECK (year IS NULL OR year BETWEEN 1 AND 9999)');
            DB::statement("ALTER TABLE archive_records ADD CONSTRAINT archive_record_texts_object CHECK (jsonb_typeof(texts) = 'object')");
            DB::statement("ALTER TABLE archive_records ADD CONSTRAINT archive_record_dates_array CHECK (jsonb_typeof(dates) = 'array')");
        });
    }

    public function down(): void
    {
        throw new RuntimeException('This data-preserving simplification requires a forward migration; removed counters and original legacy spellings cannot be restored.');
    }
};
