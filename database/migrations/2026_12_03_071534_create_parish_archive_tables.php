<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parishes', function (Blueprint $table): void {
            $table->id();
            $table->string('name_be');
            $table->jsonb('alternative_names')->nullable();
            $table->string('confession')->nullable();
            $table->jsonb('confessions')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
        Schema::create('settlements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parish_id')->constrained()->restrictOnDelete();
            $table->string('name_be');
            $table->jsonb('alternative_names')->nullable();
            $table->string('settlement_type')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });
        Schema::create('metric_books', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parish_id')->constrained()->restrictOnDelete();
            $table->integer('year');
            $table->unsignedInteger('version')->default(1);
            $table->unique(['parish_id', 'year']);
            $table->timestamps();
        });
        Schema::create('revision_materials', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('settlement_id')->constrained()->restrictOnDelete();
            $table->integer('year')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->index('settlement_id');
            $table->unique(['settlement_id', 'year']);
            $table->timestamps();
        });
        Schema::create('archive_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('metric_book_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('revision_material_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('record_kind');
            $table->string('household_number')->nullable();
            $table->jsonb('texts');
            $table->jsonb('dates');
            $table->text('note')->nullable();
            $table->text('citation')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['metric_book_id', 'record_kind', 'id']);
            $table->index(['revision_material_id', 'id']);
        });
        DB::statement("ALTER TABLE archive_records ADD CONSTRAINT archive_record_parent_kind CHECK ((metric_book_id IS NOT NULL AND revision_material_id IS NULL AND record_kind IN ('BirthBaptism','Marriage','DeathBurial')) OR (metric_book_id IS NULL AND revision_material_id IS NOT NULL AND record_kind = 'RevisionHousehold'))");
        DB::statement('ALTER TABLE metric_books ADD CONSTRAINT metric_book_values CHECK (year BETWEEN 1 AND 9999 AND version > 0)');
        DB::statement('ALTER TABLE revision_materials ADD CONSTRAINT revision_material_values CHECK ((year IS NULL OR year BETWEEN 1 AND 9999) AND version > 0)');
        DB::statement("ALTER TABLE archive_records ADD CONSTRAINT archive_record_no_excerpt CHECK (NOT jsonb_exists(texts, 'excerpt'))");
        DB::statement("ALTER TABLE archive_records ADD CONSTRAINT archive_record_household_fields CHECK ((record_kind = 'RevisionHousehold' AND dates = '[]'::jsonb) OR (record_kind <> 'RevisionHousehold' AND household_number IS NULL))");
        DB::statement('CREATE UNIQUE INDEX revision_materials_settlement_unknown_year_unique ON revision_materials (settlement_id) WHERE year IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('archive_records');
        Schema::dropIfExists('revision_materials');
        Schema::dropIfExists('metric_books');
        Schema::dropIfExists('settlements');
        Schema::dropIfExists('parishes');
    }
};
