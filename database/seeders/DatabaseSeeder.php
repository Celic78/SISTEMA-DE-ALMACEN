<?php

namespace Database\Seeders;

use App\Models\CategoriaSolicitud;
use App\Models\MatrizPrioridad;
use App\Models\Rol;
use App\Models\SeccionAlmacen;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(CatalogoPlantelSeeder::class);

        foreach (['Electrónico', 'Eléctrico', 'Inmueble', 'Accesorio', 'Plomería', 'Otro'] as $categoria) {
            CategoriaSolicitud::firstOrCreate(['nombre_categoria' => $categoria]);
        }

        foreach (['Crítica' => 2, 'Alta' => 8, 'Media' => 24, 'Baja' => 72] as $nivel => $horas) {
            MatrizPrioridad::firstOrCreate(['nivel' => $nivel], ['tiempo_respuesta_hrs' => $horas]);
        }

        foreach (['Cables', 'Muebles', 'Insumos', 'Herramientas'] as $seccion) {
            SeccionAlmacen::firstOrCreate(['nombre_seccion' => $seccion]);
        }

        if (! app()->environment('local', 'testing')) {
            return;
        }

        $cuentas = [
            'personal' => ['9000002' => 'Ana Torres', '9000003' => 'Luis Vega'],
            'profesor' => ['9000004' => 'Elena Rojas', '9000005' => 'Mario Luna'],
            'coordinador' => ['9000001' => 'Clara Ruiz'],
            'tecnico' => ['9000006' => 'Pablo Cruz', '9000007' => 'Sofia Reyes'],
            'almacen' => ['9000008' => 'Rosa Silva', '9000009' => 'Hugo Leon'],
        ];

        DB::transaction(function () use ($cuentas): void {
            foreach ($cuentas as $tipo => $nombres) {
                $rol = Rol::firstOrCreate(['nombre_rol' => ucfirst($tipo)]);

                foreach ($nombres as $matricula => $nombre) {
                    $correo = $matricula.'@'.$tipo.'.uptex.edu.mx';

                    $usuario = User::firstOrCreate(['email' => $correo], [
                        'name' => $nombre,
                        'password' => 'MantrescDemo2026!',
                        'email_tipo' => $tipo,
                    ]);
                    if ($usuario->wasRecentlyCreated) {
                        $usuario->roles()->attach($rol->getKey(), $tipo === 'tecnico' ? [
                            'turno_tecnico' => $matricula === array_key_first($nombres) ? 'matutino' : 'vespertino',
                        ] : []);
                    }
                }
            }
        });
    }
}
