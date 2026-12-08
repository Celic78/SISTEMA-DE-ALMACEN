<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cupos_correo_recuperacion', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $table->date('fecha');
            $table->unsignedTinyInteger('envios');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cupos_correo_recuperacion');
    }
};
