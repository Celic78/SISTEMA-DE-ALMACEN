<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        $publico = Storage::disk('public');
        $privado = Storage::disk('local');

        foreach ($publico->allFiles('evidencias') as $ruta) {
            $archivo = $publico->readStream($ruta);

            if (! is_resource($archivo)) {
                throw new RuntimeException("No se pudo leer la evidencia {$ruta}.");
            }

            try {
                if (! $privado->put($ruta, $archivo)) {
                    throw new RuntimeException("No se pudo mover la evidencia {$ruta} a la carpeta privada.");
                }
            } finally {
                if (is_resource($archivo)) {
                    fclose($archivo);
                }
            }

            if (! $publico->delete($ruta)) {
                throw new RuntimeException("No se pudo retirar la copia pública de {$ruta}.");
            }
        }
    }

    public function down(): void
    {
        // Las evidencias deben permanecer privadas al revertir la migración.
    }
};
