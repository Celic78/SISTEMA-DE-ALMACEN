<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $cuentas = [
            'clara.ruiz@coordinador.mx' => '9000001@coordinador.uptex.edu.mx',
            'ana.torres@alumno.mx' => '9000002@alumno.uptex.edu.mx',
            'luis.vega@alumno.mx' => '9000003@alumno.uptex.edu.mx',
            'elena.rojas@profesor.mx' => '9000004@profesor.uptex.edu.mx',
            'mario.luna@profesor.mx' => '9000005@profesor.uptex.edu.mx',
            'pablo.cruz@tecnico.mx' => '9000006@tecnico.uptex.edu.mx',
            'sofia.reyes@tecnico.mx' => '9000007@tecnico.uptex.edu.mx',
            'rosa.silva@almacen.mx' => '9000008@almacen.uptex.edu.mx',
            'hugo.leon@almacen.mx' => '9000009@almacen.uptex.edu.mx',
        ];

        DB::transaction(function () use ($cuentas): void {
            foreach ($cuentas as $anterior => $nuevo) {
                $cuenta = DB::table('users')->where('email', $anterior)->lockForUpdate()->first(['id']);

                if ($cuenta === null) {
                    continue;
                }

                if (DB::table('users')->where('email', $nuevo)->exists()) {
                    throw new RuntimeException("El correo {$nuevo} ya pertenece a otra cuenta.");
                }

                DB::table('users')->where('id', $cuenta->id)->update(['email' => $nuevo]);
            }
        }, 3);
    }

    public function down(): void
    {
        // Los correos institucionales vigentes se conservan al revertir.
    }
};
