<?php

use App\Models\BienEspacio;
use App\Services\CodigoBienEspacio;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('bienes_espacio', 'codigo_inventario_anterior')) {
            Schema::table('bienes_espacio', function (Blueprint $table): void {
                $table->string('codigo_inventario_anterior', 60)->nullable();
            });
        }

        DB::transaction(function (): void {
            $codigos = new CodigoBienEspacio;
            BienEspacio::with('espacio.edificio')->chunkById(200, function ($bienes) use ($codigos): void {
                foreach ($bienes as $bien) {
                    $anterior = $bien->codigo_inventario;
                    if (preg_match(CodigoBienEspacio::FORMATO, $anterior)) {
                        continue;
                    }

                    $sufijo = preg_match('/^DEMO-E[0-9]+-A[0-9]+-([A-Z]{2,4}-[0-9]{2,})$/D', $anterior, $partes)
                        ? $partes[1]
                        : null;
                    DB::table('bienes_espacio')->where('id', $bien->getKey())->update([
                        'codigo_inventario_anterior' => $anterior,
                        'codigo_inventario' => $codigos->siguiente($bien->espacio, $bien->nombre, $sufijo),
                    ]);
                }
            });
        });
    }

    public function down(): void
    {
        DB::table('bienes_espacio')->whereNotNull('codigo_inventario_anterior')
            ->update(['codigo_inventario' => DB::raw('codigo_inventario_anterior')]);

        Schema::table('bienes_espacio', function (Blueprint $table): void {
            $table->dropColumn('codigo_inventario_anterior');
        });
    }
};
