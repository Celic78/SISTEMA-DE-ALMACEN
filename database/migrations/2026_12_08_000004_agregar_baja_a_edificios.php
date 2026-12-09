<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('edificios', function (Blueprint $table): void {
            $table->timestamp('baja_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('edificios', function (Blueprint $table): void {
            $table->dropColumn('baja_en');
        });
    }
};
