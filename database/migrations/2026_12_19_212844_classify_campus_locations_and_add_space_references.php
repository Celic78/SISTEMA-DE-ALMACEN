<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('edificios', function (Blueprint $table): void {
            $table->boolean('es_area_externa')->default(false);
        });
        Schema::table('espacios', function (Blueprint $table): void {
            $table->text('referencia_bienes')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('espacios', function (Blueprint $table): void {
            $table->dropColumn('referencia_bienes');
        });
        Schema::table('edificios', function (Blueprint $table): void {
            $table->dropColumn('es_area_externa');
        });
    }
};
