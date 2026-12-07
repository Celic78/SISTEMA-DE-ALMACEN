<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cupos_diarios_registro', function (Blueprint $table): void {
            $table->date('fecha')->primary();
            $table->unsignedSmallInteger('solicitudes')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cupos_diarios_registro');
    }
};
