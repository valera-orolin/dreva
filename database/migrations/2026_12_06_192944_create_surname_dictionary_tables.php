<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surnames', function (Blueprint $table): void {
            $table->id();
            foreach (['be', 'ru', 'pl'] as $language) {
                $table->string('name_'.$language)->nullable();
                $table->string('normalized_'.$language)->nullable()->storedAs("lower(btrim(name_{$language}, E' \\t\\n\\r\\v\\f' || chr(133) || chr(160) || chr(5760) || chr(8192) || chr(8193) || chr(8194) || chr(8195) || chr(8196) || chr(8197) || chr(8198) || chr(8199) || chr(8200) || chr(8201) || chr(8202) || chr(8232) || chr(8233) || chr(8239) || chr(8287) || chr(12288)))")->unique();
            }
            $table->jsonb('alternative_names')->default('[]');
            $table->timestamps();
        });
        DB::statement("ALTER TABLE surnames ADD CONSTRAINT surnames_primary_required CHECK (NULLIF(normalized_be, '') IS NOT NULL OR NULLIF(normalized_ru, '') IS NOT NULL OR NULLIF(normalized_pl, '') IS NOT NULL)");
        Schema::create('parish_surname', function (Blueprint $table): void {
            $table->foreignId('parish_id')->constrained()->cascadeOnDelete();
            $table->foreignId('surname_id')->constrained()->cascadeOnDelete();
            $table->primary(['parish_id', 'surname_id']);
            $table->index('surname_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parish_surname');
        Schema::dropIfExists('surnames');
    }
};
