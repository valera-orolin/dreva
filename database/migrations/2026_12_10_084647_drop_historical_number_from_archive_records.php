<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('archive_records', function (Blueprint $table): void {
            $table->dropColumn('historical_number');
        });
    }

    public function down(): void
    {
        Schema::table('archive_records', function (Blueprint $table): void {
            $table->string('historical_number')->nullable();
        });
    }
};
