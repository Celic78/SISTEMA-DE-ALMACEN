<?php

namespace Database\Seeders;

use App\Models\Edificio;
use App\Models\Espacio;
use App\Models\Plantel;
use App\Services\CodigoBienEspacio;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Replaces the active demonstration location catalog with the supplied
 * institutional facilities while retaining archived locations for history.
 */
class CatalogoNuevaEscuelaSeeder extends Seeder
{
    /** @var array<string, int> */
    private array $secuenciasBienes = [];

    /** @var list<string> */
    private array $nombresEdificios = [
        'Docencia 1', 'Rectoría', 'Docencia 2', 'Laboratorios y Talleres',
        'Cafetería', 'Papelería', 'Taller de música',
    ];

    public function run(CodigoBienEspacio $codigos): void
    {
        DB::transaction(function () use ($codigos): void {
            $plantel = Plantel::firstOrCreate(
                ['nombre' => Plantel::PRINCIPAL],
                ['direccion' => 'Por registrar'],
            );

            $edificios = [];
            foreach ($this->nombresEdificios as $nombre) {
                $edificios[$nombre] = $plantel->edificios()->firstOrCreate(['nombre' => $nombre]);
                if ($edificios[$nombre]->baja_en !== null) {
                    Edificio::whereKey($edificios[$nombre]->getKey())->update(['baja_en' => null]);
                    $edificios[$nombre]->baja_en = null;
                }
            }

            $plantel->edificios()->whereNull('baja_en')
                ->whereNotIn('nombre', $this->nombresEdificios)
                ->update(['baja_en' => now(), 'updated_at' => now()]);

            $this->limpiarInstalacionesAnteriores($plantel);

            $this->docenciaUno($edificios['Docencia 1'], $codigos);
            $this->rectoria($edificios['Rectoría'], $codigos);
            $this->docenciaDos($edificios['Docencia 2']);
            $this->laboratorios($edificios['Laboratorios y Talleres']);
            foreach (['Cafetería', 'Papelería', 'Taller de música'] as $nombre) {
                $modulo = $this->espacio($edificios[$nombre], null, $nombre, 'Área', 'Exterior');
                $this->espacio($edificios[$nombre], $modulo, 'Área de servicio', 'Área', 'Exterior');
            }
        });
    }

    /**
     * Removes legacy catalog rows only when no report, asset, or user points
     * to their spaces. Referenced facilities remain archived for traceability.
     */
    private function limpiarInstalacionesAnteriores(Plantel $plantel): void
    {
        $edificiosAnteriores = $plantel->edificios()
            ->whereNotIn('nombre', $this->nombresEdificios)
            ->with('espacios')
            ->get();

        foreach ($edificiosAnteriores as $edificio) {
            $espacios = $edificio->espacios;
            $idsEspacios = $espacios->modelKeys();

            if ($idsEspacios === []) {
                $edificio->delete();
                continue;
            }

            $tieneReferencias = collect([
                ['table' => 'solicitudes', 'column' => 'id_espacio'],
                ['table' => 'bienes_espacio', 'column' => 'id_espacio'],
                ['table' => 'users', 'column' => 'id_espacio'],
            ])->contains(fn (array $referencia): bool =>
                Schema::hasTable($referencia['table'])
                && DB::table($referencia['table'])->whereIn($referencia['column'], $idsEspacios)->exists()
            );

            if ($tieneReferencias) {
                if ($edificio->baja_en === null) {
                    Edificio::whereKey($edificio->getKey())->update(['baja_en' => now()]);
                }
                continue;
            }

            // The self-referencing parent FK is RESTRICT, so delete leaves first.
            $pendientes = $espacios;
            while ($pendientes->isNotEmpty()) {
                $idsConHijos = $pendientes->pluck('id_espacio_padre')->filter()->all();
                $hojas = $pendientes->reject(fn (Espacio $espacio): bool =>
                    in_array($espacio->getKey(), $idsConHijos, false)
                );

                if ($hojas->isEmpty()) {
                    // Malformed hierarchy: retain it safely instead of risking data loss.
                    if ($edificio->baja_en === null) {
                        Edificio::whereKey($edificio->getKey())->update(['baja_en' => now()]);
                    }
                    continue 2;
                }

                Espacio::whereIn('id_espacio', $hojas->modelKeys())->delete();
                $idsEliminados = $hojas->modelKeys();
                $pendientes = $pendientes->reject(fn (Espacio $espacio): bool =>
                    in_array($espacio->getKey(), $idsEliminados, false)
                );
            }

            $edificio->delete();
        }
    }

    private function docenciaUno(Edificio $edificio, CodigoBienEspacio $codigos): void
    {
        $baja = $this->planta($edificio, 'Planta baja');
        $direccion = $this->area($edificio, $baja, 'Dirección Académica');
        $this->cubiculos($edificio, $direccion, 3, 'Cubículo');

        $enfermeria = $this->area($edificio, $baja, 'Área de Enfermería y Nutrición');
        $this->cubiculos($edificio, $enfermeria, 8, 'Cubículo');
        $this->espacio($edificio, $enfermeria, 'Lactario', 'Área', 'Planta baja');
        $this->area($edificio, $baja, 'Área de Sistemas');
        $this->area($edificio, $baja, 'Auditorio');
        $aulasBaja = $this->area($edificio, $baja, 'Aulas de planta baja');
        $aulasBajaIndividuales = $this->aulas($edificio, $aulasBaja, 10, 'Planta baja');
        foreach (array_slice($aulasBajaIndividuales, 0, 8) as $indice => $aula) {
            $this->bienes($aula, $codigos, 'Televisor', 'Equipo', 1, 'Aula '.$this->numeroDesdeNombre($aula->nombre_espacio));
        }
        foreach (array_slice($aulasBajaIndividuales, 8, 2) as $aula) {
            $this->bienes($aula, $codigos, 'Proyector', 'Equipo', 1, $aula->nombre_espacio);
        }
        $this->banos($edificio, $baja, 2, $codigos);
        $this->area($edificio, $baja, 'Ventanillas de atención');

        $pasilloBaja = $this->espacio($edificio, $baja, 'Pasillo', 'Zona', 'Planta baja');
        $this->bienes($pasilloBaja, $codigos, 'Casillero', 'Mobiliario', 147);
        $this->bienes($pasilloBaja, $codigos, 'Banca de pasillo', 'Mobiliario', 11);
        $this->bienes($pasilloBaja, $codigos, 'Bote de basura de pasillo', 'Accesorio', 3);
        $this->bienes($pasilloBaja, $codigos, 'Maceta', 'Accesorio', 7);
        $this->bienes($pasilloBaja, $codigos, 'Extintor', 'Equipo de seguridad', 3);
        $this->bienes($pasilloBaja, $codigos, 'Cámara normal', 'Equipo de seguridad', 4);
        $this->bienes($pasilloBaja, $codigos, 'Cámara ojo de pescado', 'Equipo de seguridad', 3);
        $this->bienes($pasilloBaja, $codigos, 'Módulo de separación de basura', 'Accesorio', 4);
        $this->bienes($pasilloBaja, $codigos, 'Tablero de avisos', 'Mobiliario', 1);
        $this->bienes($pasilloBaja, $codigos, 'Dispensador de agua', 'Equipo', 1);
        $this->accesos($edificio, $baja);

        $alta = $this->planta($edificio, 'Planta alta');
        $vinculacion = $this->area($edificio, $alta, 'Departamento de Vinculación');
        $this->cubiculos($edificio, $vinculacion, 8, 'Cubículo');
        $this->area($edificio, $alta, 'Área de Psicología');
        $this->area($edificio, $alta, 'Sala de profesores');
        $aulasAlta = $this->area($edificio, $alta, 'Aulas de planta alta');
        $aulas = $this->aulas($edificio, $aulasAlta, 17, 'Planta alta');
        foreach ($aulas as $indice => $aula) {
            $this->bienes($aula, $codigos, 'Mesa para alumno', 'Mobiliario', 26, $aula->nombre_espacio);
            $this->bienes($aula, $codigos, 'Silla para alumno', 'Mobiliario', 52, $aula->nombre_espacio);
            $this->bienes($aula, $codigos, 'Mesa de profesor', 'Mobiliario', 1, $aula->nombre_espacio);
            $this->bienes($aula, $codigos, 'Silla de profesor', 'Mobiliario', 1, $aula->nombre_espacio);

            if ($indice < 10) {
                $this->bienes($aula, $codigos, 'Proyector', 'Equipo', 1, $aula->nombre_espacio);
            } elseif ($indice < 16) {
                $this->bienes($aula, $codigos, 'Televisor', 'Equipo', 1, $aula->nombre_espacio);
            }
        }
        $this->banos($edificio, $alta, 2, $codigos);
        $descanso = $this->area($edificio, $alta, 'Sala de descanso');
        $this->bienes($descanso, $codigos, 'Sillón modular', 'Mobiliario', 4);

        $pasilloAlta = $this->espacio($edificio, $alta, 'Pasillo', 'Zona', 'Planta alta');
        $this->bienes($pasilloAlta, $codigos, 'Casillero', 'Mobiliario', 138);
        $this->bienes($pasilloAlta, $codigos, 'Banca de pasillo', 'Mobiliario', 11);
        $this->bienes($pasilloAlta, $codigos, 'Bote de basura de pasillo', 'Accesorio', 5);
        $this->bienes($pasilloAlta, $codigos, 'Maceta', 'Accesorio', 10);
        $this->bienes($pasilloAlta, $codigos, 'Extintor', 'Equipo de seguridad', 3);
        $this->bienes($pasilloAlta, $codigos, 'Cámara normal', 'Equipo de seguridad', 3);
        $this->bienes($pasilloAlta, $codigos, 'Cámara ojo de pescado', 'Equipo de seguridad', 3);
        $this->ventanas($pasilloAlta, $codigos, ['Grande' => 2, 'Mediana grande' => 2, 'Mediana' => 4, 'Chica' => 4]);
        $this->accesos($edificio, $alta);
    }

    private function rectoria(Edificio $edificio, CodigoBienEspacio $codigos): void
    {
        $baja = $this->planta($edificio, 'Planta baja');
        $this->area($edificio, $baja, 'Recepción');
        $mantenimiento = $this->area($edificio, $baja, 'Mantenimiento e Infraestructura');
        $this->cubiculos($edificio, $mantenimiento, 10, 'Cubículo');
        $this->espacio($edificio, $mantenimiento, 'Baños propios', 'Baño', 'Planta baja');
        foreach ([
            'Dirección de Administración y Finanzas', 'Recursos Humanos',
            'Coordinación de Idioma Inglés', 'Sala de usos múltiples',
        ] as $area) {
            $this->area($edificio, $baja, $area);
        }

        $biblioteca = $this->area($edificio, $baja, 'Biblioteca');
        $this->cubiculos($edificio, $biblioteca, 3, 'Cubículo interno');
        $this->bienes($biblioteca, $codigos, 'Mesa larga', 'Mobiliario', 10);
        $this->bienes($biblioteca, $codigos, 'Librero o estante', 'Mobiliario', 13);
        $this->area($edificio, $biblioteca, 'Área de cómputo con mamparas de vidrio');
        $this->area($edificio, $baja, 'Baños generales');

        $descansoUno = $this->area($edificio, $baja, 'Zona de descanso 1');
        $this->bienes($descansoUno, $codigos, 'Sillón', 'Mobiliario', 3);
        $this->bienes($descansoUno, $codigos, 'Silla', 'Mobiliario', 1);
        $this->bienes($descansoUno, $codigos, 'Mesita', 'Mobiliario', 1);
        $descansoDos = $this->area($edificio, $baja, 'Zona de descanso 2');
        $this->bienes($descansoDos, $codigos, 'Sillón', 'Mobiliario', 1);
        $this->bienes($descansoDos, $codigos, 'Sillón chico', 'Mobiliario', 5);
        $this->bienes($descansoDos, $codigos, 'Sillón silla', 'Mobiliario', 1);
        $this->bienes($descansoDos, $codigos, 'Mesita', 'Mobiliario', 1);
        $this->bienes($baja, $codigos, 'Máquina de café', 'Equipo', 1);
        $this->bienes($baja, $codigos, 'Extintor', 'Equipo de seguridad', 2);
        $this->bienes($baja, $codigos, 'Maceta', 'Accesorio', 8);
        $this->bienes($baja, $codigos, 'Aire acondicionado', 'Equipo', 2);
        $this->espacio($edificio, $baja, 'Elevador', 'Acceso', 'Planta baja');

        $alta = $this->planta($edificio, 'Planta alta');
        $descanso = $this->area($edificio, $alta, 'Zona de descanso');
        $this->bienes($descanso, $codigos, 'Sillón chico', 'Mobiliario', 4);
        $this->bienes($descanso, $codigos, 'Sillón largo', 'Mobiliario', 1);
        $this->bienes($descanso, $codigos, 'Sillón mediano', 'Mobiliario', 2);
        $this->bienes($descanso, $codigos, 'Silla', 'Mobiliario', 1);
        $this->bienes($descanso, $codigos, 'Mesita', 'Mobiliario', 1);
        $maestros = $this->area($edificio, $alta, 'Cubículos de maestros');
        $this->cubiculos($edificio, $maestros, 4, 'Cubículo');

        $ladoIzquierdo = $this->area($edificio, $alta, 'Lado izquierdo');
        $labUno = $this->espacio($edificio, $ladoIzquierdo, 'Laboratorio de cómputo 1', 'Laboratorio', 'Planta alta');
        $this->aulas($edificio, $ladoIzquierdo, 2, 'Planta alta');
        foreach ([
            'Planeación y Evaluación', 'Titular de Transparencia / Módulo de Información', 'Unidad de Género',
        ] as $nombre) {
            $this->espacio($edificio, $ladoIzquierdo, $nombre, 'Oficina', 'Planta alta');
        }

        $ladoDerecho = $this->area($edificio, $alta, 'Lado derecho');
        $this->espacio($edificio, $ladoDerecho, 'Cubículo de Rectoría', 'Oficina', 'Planta alta');
        $labDos = $this->espacio($edificio, $ladoDerecho, 'Laboratorio de cómputo 2 (Centro de Cómputo)', 'Laboratorio', 'Planta alta');
        $this->espacio($edificio, $ladoDerecho, 'Laboratorio de Impresión 3D', 'Laboratorio', 'Planta alta');
        $this->aulas($edificio, $ladoDerecho, 1, 'Planta alta');
        $labsUbicacionPendiente = $this->area($edificio, $alta, 'Laboratorio de cómputo restante; ubicación por confirmar');
        $labTres = $this->espacio($edificio, $labsUbicacionPendiente, 'Laboratorio de cómputo 3', 'Laboratorio', 'Planta alta');
        foreach ([$labUno, $labDos, $labTres] as $laboratorio) {
            $this->bienes($laboratorio, $codigos, 'Proyector', 'Equipo', 1, $laboratorio->nombre_espacio);
            $this->bienes($laboratorio, $codigos, 'Pantalla o lona de proyección', 'Equipo', 1, $laboratorio->nombre_espacio);
        }
        $this->espacio($edificio, $alta, 'Escalera interior de madera', 'Acceso', 'Planta alta');
        $this->espacio($edificio, null, 'Escalera exterior 1', 'Acceso', 'Exterior');
        $this->espacio($edificio, null, 'Escalera exterior 2', 'Acceso', 'Exterior');
    }

    private function docenciaDos(Edificio $edificio): void
    {
        $baja = $this->planta($edificio, 'Planta baja');
        $this->area($edificio, $baja, 'Departamento de Servicios Escolares');
        $laboratorios = $this->area($edificio, $baja, 'Laboratorios');
        $this->espaciosNumerados($edificio, $laboratorios, 'Laboratorio', 'Laboratorio', 2, 'Planta baja');
        $this->banos($edificio, $baja, 2, null);
        $this->espacio($edificio, $baja, 'Escaleras', 'Acceso', 'Planta baja');

        $alta = $this->planta($edificio, 'Planta alta');
        $this->aulas($edificio, $alta, 6, 'Planta alta');
        $this->espacio($edificio, $alta, 'Pasillo exterior con barandal blanco', 'Zona', 'Planta alta');
    }

    private function laboratorios(Edificio $edificio): void
    {
        $planta = $this->planta($edificio, 'Planta baja');
        foreach (['Recursos Materiales', 'Archivo', 'Deportes', 'Purificadora'] as $nombre) {
            $this->area($edificio, $planta, $nombre);
        }
        $this->banos($edificio, $planta, 2, null);
        $this->aulas($edificio, $planta, 1, 'Planta baja');
        $laboratorios = $this->area($edificio, $planta, 'Laboratorios');
        $this->espaciosNumerados($edificio, $laboratorios, 'Laboratorio', 'Laboratorio', 2, 'Planta baja');
        foreach (['Laboratorio de Robótica', 'Laboratorio de Electrónica', 'Laboratorio de Manufactura Avanzada'] as $nombre) {
            $this->espacio($edificio, $planta, $nombre, 'Laboratorio', 'Planta baja');
        }
        $this->espacio($edificio, $planta, 'Explanada con bancas metálicas', 'Zona', 'Planta baja');
    }

    private function planta(Edificio $edificio, string $nombre): Espacio
    {
        return $this->espacio($edificio, null, $nombre, 'Planta', $nombre);
    }

    private function area(Edificio $edificio, Espacio $planta, string $nombre): Espacio
    {
        return $this->espacio($edificio, $planta, $nombre, 'Área', $planta->piso);
    }

    private function espacio(Edificio $edificio, ?Espacio $padre, string $nombre, string $tipo, string $piso): Espacio
    {
        $espacio = Espacio::firstOrCreate([
            'id_edificio' => $edificio->getKey(),
            'id_espacio_padre' => $padre?->getKey(),
            'nombre_espacio' => $nombre,
        ], [
            'tipo_espacio' => $tipo,
            'piso' => $piso,
        ]);
        $espacio->setRelation('edificio', $edificio);

        return $espacio;
    }

    /** @return list<Espacio> */
    private function aulas(Edificio $edificio, Espacio $padre, int $cantidad, string $piso): array
    {
        return $this->espaciosNumerados($edificio, $padre, 'Aula', 'Aula', $cantidad, $piso);
    }

    /** @return list<Espacio> */
    private function espaciosNumerados(Edificio $edificio, Espacio $padre, string $nombre, string $tipo, int $cantidad, string $piso): array
    {
        $espacios = [];
        for ($indice = 1; $indice <= $cantidad; $indice++) {
            $espacios[] = $this->espacio($edificio, $padre, $nombre.' '.$indice, $tipo, $piso);
        }

        return $espacios;
    }

    private function cubiculos(Edificio $edificio, Espacio $padre, int $cantidad, string $nombre): void
    {
        $this->espaciosNumerados($edificio, $padre, $nombre, 'Oficina', $cantidad, $padre->piso);
    }

    private function banos(Edificio $edificio, Espacio $planta, int $cantidad, ?CodigoBienEspacio $codigos): void
    {
        for ($indice = 1; $indice <= $cantidad; $indice++) {
            $bano = $this->espacio($edificio, $planta, 'Baño '.$indice, 'Baño', $planta->piso);
            if ($codigos !== null) {
                $this->bienes($bano, $codigos, 'Sanitario individual', 'Instalación fija', 6);
                $this->bienes($bano, $codigos, 'Bote de basura', 'Accesorio', 1);
            }
        }
    }

    private function accesos(Edificio $edificio, Espacio $planta): void
    {
        $this->espacio($edificio, $planta, 'Escaleras centrales', 'Acceso', $planta->piso);
        $this->espacio($edificio, $planta, 'Escaleras laterales', 'Acceso', $planta->piso);
    }

    /** @param array<string, int> $ventanas */
    private function ventanas(Espacio $espacio, CodigoBienEspacio $codigos, array $ventanas): void
    {
        foreach ($ventanas as $tamano => $cantidad) {
            $this->bienes($espacio, $codigos, 'Ventana '.$tamano, 'Instalación fija', $cantidad);
        }
    }

    private function bienes(
        Espacio $espacio,
        CodigoBienEspacio $codigos,
        string $nombre,
        string $tipo,
        int $cantidad,
        ?string $ubicacion = null,
    ): void {
        $prefijo = $codigos->prefijo($espacio);
        $clave = $codigos->clave($nombre);
        $secuenciaKey = $espacio->getKey().':'.$clave;
        $filas = [];
        $ahora = now();

        for ($indice = 1; $indice <= $cantidad; $indice++) {
            $numero = $this->secuenciasBienes[$secuenciaKey] = ($this->secuenciasBienes[$secuenciaKey] ?? 0) + 1;
            $codigo = $prefijo.'-'.$clave.'-'.sprintf('%02d', $numero);
            $nombreVisible = $cantidad === 1 ? $nombre : $nombre.' '.sprintf('%02d', $indice);
            $filas[] = [
                'id_espacio' => $espacio->getKey(),
                'codigo_inventario' => $codigo,
                'numero_serie' => $codigo,
                'nombre' => $nombreVisible,
                'tipo' => $tipo,
                'ubicacion_interna' => $ubicacion ?? 'Área general; ubicación interna por precisar',
                'estado' => 'bueno',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        foreach (array_chunk($filas, 400) as $lote) {
            DB::table('bienes_espacio')->insertOrIgnore($lote);
        }
    }

    private function numeroDesdeNombre(string $nombre): string
    {
        return (string) preg_replace('/\D+/', '', $nombre);
    }
}
