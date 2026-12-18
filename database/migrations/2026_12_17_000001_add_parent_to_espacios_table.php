<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('espacios', 'id_espacio_padre')) {
            return;
        }

        Schema::table('espacios', function (Blueprint $table): void {
            $table->foreignId('id_espacio_padre')->nullable()->after('id_edificio')
                ->constrained('espacios', 'id_espacio')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('espacios', 'id_espacio_padre')) {
            return;
        }

        Schema::table('espacios', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('id_espacio_padre');
        });
    }
};
