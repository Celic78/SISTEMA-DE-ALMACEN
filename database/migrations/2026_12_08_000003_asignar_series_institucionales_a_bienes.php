<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bienes_espacio', 'serie_fabricante')) {
            Schema::table('bienes_espacio', function (Blueprint $table): void {
                $table->string('serie_fabricante', 80)->nullable();
            });
        }

        DB::table('bienes_espacio')
            ->where(fn ($bienes) => $bienes->whereNull('numero_serie')
                ->orWhereColumn('numero_serie', '!=', 'codigo_inventario'))
            ->update([
                'serie_fabricante' => DB::raw('COALESCE(serie_fabricante, numero_serie)'),
                'numero_serie' => DB::raw('codigo_inventario'),
            ]);
    }

    public function down(): void
    {
        DB::table('bienes_espacio')->update(['numero_serie' => DB::raw('serie_fabricante')]);

        Schema::table('bienes_espacio', function (Blueprint $table): void {
            $table->dropColumn('serie_fabricante');
        });
    }
};
