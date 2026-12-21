<?php

namespace Database\Seeders;

use App\Models\Edificio;
use App\Models\Espacio;
use App\Models\Plantel;
use App\Services\CodigoBienEspacio;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the active demonstration location catalog with the supplied
 * institutional facilities while retaining archived locations for history.
 */
class CatalogoNuevaEscuelaSeeder extends Seeder
{
    /** @var array<string, int> */
    private array $secuenciasBienes = [];

    private const EDIFICIOS = ['Docencia 1', 'Rectoría', 'Docencia 2', 'Laboratorios y Talleres'];

    private const EXTERNAS = ['Cafetería', 'Papelería', 'Taller de música'];

    public function run(CodigoBienEspacio $codigos): void
    {
        $this->secuenciasBienes = [];
        DB::transaction(function () use ($codigos): void {
            $plantel = Plantel::firstOrCreate(['nombre' => Plantel::PRINCIPAL], ['direccion' => 'Por registrar']);

            // Solo se archivan las ubicaciones de demostración. Se conserva su historial.
            $plantel->edificios()->whereNull('baja_en')
                ->whereIn('nombre', ['Edificio 1', 'Edificio 2', 'Edificio 3', 'Edificio 4', 'Edificio 5'])
                ->update(['baja_en' => now()]);

            $edificios = [];
            foreach (array_merge(self::EDIFICIOS, self::EXTERNAS) as $nombre) {
                $edificio = $plantel->edificios()->firstOrCreate(['nombre' => $nombre]);
                $edificio->es_area_externa = in_array($nombre, self::EXTERNAS, true);
                $edificio->baja_en = null;
                $edificio->save();
                $edificios[$nombre] = $edificio;
            }

            $this->docenciaUno($edificios['Docencia 1'], $codigos);
            $this->rectoria($edificios['Rectoría'], $codigos);
            $this->docenciaDos($edificios['Docencia 2']);
            $this->laboratorios($edificios['Laboratorios y Talleres']);
            foreach (self::EXTERNAS as $nombre) {
                $modulo = $this->espacio($edificios[$nombre], null, $nombre, 'Área', 'Exterior');
                if ($nombre === 'Cafetería') {
                    $this->cantidades($modulo, ['Mesas' => 15, 'Sillas' => 60], 'Mobiliario estimado del comedor. 15 mesas y 60 sillas, con cuatro sillas por mesa.');
                } elseif ($nombre === 'Taller de música') {
                    $this->cantidades($modulo, ['Mesas' => 6, 'Sillas' => 12], 'Mobiliario estimado del taller. 6 mesas y 12 sillas.');
                }
            }
        });
    }

    /** @param array<string, int|string> $cantidades */
    private function cantidades(Espacio $espacio, array $cantidades, string $textoAnterior): void
    {
        $actual = $espacio->referencia_bienes;
        if (blank($actual) || $actual === $textoAnterior || str_starts_with($actual, 'Referencia por salón: 26 mesas, 52 sillas')) {
            $espacio->referencia_bienes = json_encode(['cantidades' => $cantidades], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $espacio->save();
        }
    }

    private function referencia(Espacio $espacio, string $texto): void
    {
        if (blank($espacio->referencia_bienes)) {
            $espacio->referencia_bienes = $texto;
            $espacio->save();
        }
    }

    private function docenciaUno(Edificio $edificio, CodigoBienEspacio $codigos): void
    {
        $baja = $this->planta($edificio, 'Planta baja');
        $direccion = $this->area($edificio, $baja, 'Dirección Académica');
        $this->cubiculos($edificio, $direccion, 3, 'Cubículo');

        $enfermeria = $this->area($edificio, $baja, 'Área de Enfermería y Nutrición');
        $this->cubiculos($edificio, $enfermeria, 8, 'Cubículo');
        $this->espacio($edificio, $enfermeria, 'Lactario', 'Oficina', 'Planta baja');
        $this->area($edificio, $baja, 'Área de Sistemas');
        $this->area($edificio, $baja, 'Auditorio');
        $aulasBaja = $this->area($edificio, $baja, 'Aulas de planta baja');
        $this->aulas($edificio, $aulasBaja, 10, 'Planta baja');
        if ($aulasBaja->referencia_bienes === '8 televisores y 2 proyectores. Falta identificar el aula de cada equipo.') {
            $aulasBaja->referencia_bienes = null;
            $aulasBaja->save();
        }
        $this->bienes($aulasBaja, $codigos, 'Televisor', 'Equipo', 8);
        $this->bienes($aulasBaja, $codigos, 'Proyector', 'Equipo', 2);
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
        if ($pasilloBaja->referencia_bienes === 'Lámparas de pasillo: 20 por hilera, número de hileras por confirmar. Módulos de separación de residuos de 4 botes cada uno, sin conteo de módulos.') {
            $pasilloBaja->referencia_bienes = null;
            $pasilloBaja->save();
        }
        $this->bienes($pasilloBaja, $codigos, 'Lámpara circular', 'Instalación fija', 15);
        $this->bienes($pasilloBaja, $codigos, 'Tablero de avisos', 'Mobiliario', 1);
        $this->bienes($pasilloBaja, $codigos, 'Dispensador de agua', 'Equipo', 1);
        $this->accesos($edificio, $baja);

        $alta = $this->planta($edificio, 'Planta alta');
        $vinculacion = $this->area($edificio, $alta, 'Departamento de Vinculación');
        $this->cubiculos($edificio, $vinculacion, 8, 'Cubículo');
        $this->area($edificio, $alta, 'Área de Psicología');
        $this->area($edificio, $alta, 'Sala de profesores');
        $aulasAlta = $this->area($edificio, $alta, 'Aulas de planta alta');
        $this->actualizarNumeracionAlta($aulasAlta);
        $this->aulas($edificio, $aulasAlta, 17, 'Planta alta', 11);
        if ($aulasAlta->referencia_bienes === '10 aulas con proyector, 6 con televisor y 1 sin equipo. Distribución por aula pendiente de identificación.') {
            $aulasAlta->referencia_bienes = null;
            $aulasAlta->save();
        }
        $this->bienes($aulasAlta, $codigos, 'Proyector', 'Equipo', 10);
        $this->bienes($aulasAlta, $codigos, 'Televisor', 'Equipo', 6);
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
        $this->bienes($pasilloAlta, $codigos, 'Lámpara de pasillo', 'Instalación fija', 60, '3 hileras de 20 lámparas');
        $this->bienes($pasilloAlta, $codigos, 'Lámpara adicional', 'Instalación fija', 9);
        $this->bienes($pasilloAlta, $codigos, 'Lámpara chica', 'Instalación fija', 3);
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
        $computo = $this->area($edificio, $biblioteca, 'Área de cómputo con mamparas de vidrio');
        if ($computo->referencia_bienes === 'Computadoras y mamparas de vidrio. Cantidades por confirmar.') {
            $computo->referencia_bienes = null;
            $computo->save();
        }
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
        $labsUbicacionPendiente = $this->espacio($edificio, null, 'Ubicación por confirmar', 'Área', 'Por confirmar');
        $labTres = $this->espacio($edificio, $labsUbicacionPendiente, 'Laboratorio de cómputo 3', 'Laboratorio', 'Por confirmar');
        foreach ([$labUno, $labDos, $labTres] as $laboratorio) {
            $this->referenciaMobiliario($laboratorio, '2 o 3');
            $this->bienes($laboratorio, $codigos, 'Proyector', 'Equipo', 1, $laboratorio->nombre_espacio);
            $this->bienes($laboratorio, $codigos, 'Pantalla o lona de proyección', 'Equipo', 1, $laboratorio->nombre_espacio);
        }
        $this->espacio($edificio, $alta, 'Escalera interior de madera', 'Acceso', 'Planta alta');
        $this->espacio($edificio, null, 'Escalera exterior 1', 'Acceso', 'Exterior');
        $this->espacio($edificio, null, 'Escalera exterior 2', 'Acceso', 'Exterior');
    }

    private function referenciaMobiliario(Espacio $laboratorio, string $extras): void
    {
        $this->cantidades($laboratorio, ['Mesas dobles' => 18, 'Sillas de estudiantes' => 36, 'Sillas adicionales' => $extras, 'Escritorio docente' => 1, 'Silla docente' => 1], 'Mobiliario estimado por laboratorio. Para estudiantes se consideran 18 mesas dobles, 36 sillas y '.$extras.' sillas adicionales. Para el docente se considera un escritorio y una silla.');
    }

    private function docenciaDos(Edificio $edificio): void
    {
        $baja = $this->planta($edificio, 'Planta baja');
        $this->area($edificio, $baja, 'Departamento de Servicios Escolares');
        $laboratorios = $this->area($edificio, $baja, 'Laboratorios');
        $salas = $this->espaciosNumerados($edificio, $laboratorios, 'Laboratorio', 'Laboratorio', 2, 'Planta baja');
        foreach ($salas as $sala) {
            $this->referenciaMobiliario($sala, '3');
        }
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
        $salas = $this->espaciosNumerados($edificio, $laboratorios, 'Laboratorio', 'Laboratorio', 2, 'Planta baja');
        foreach (['Laboratorio de Robótica', 'Laboratorio de Electrónica', 'Laboratorio de Manufactura Avanzada'] as $nombre) {
            $salas[] = $this->espacio($edificio, $planta, $nombre, 'Laboratorio', 'Planta baja');
        }
        foreach ($salas as $sala) {
            $this->cantidades($sala, ['Mesas dobles' => 20, 'Sillas' => 40, 'Sillas adicionales' => 'Por confirmar'], 'Referencia del edificio por confirmar en esta sala. Para 40 alumnos se estiman 20 mesas dobles y 40 sillas. Falta contar las sillas adicionales.');
        }
        $explanada = $this->espacio($edificio, $planta, 'Explanada con bancas metálicas', 'Zona', 'Exterior');
        if ($explanada->referencia_bienes === 'Bancas metálicas y luminarias. Cantidades por confirmar.') {
            $explanada->referencia_bienes = null;
            $explanada->save();
        }
        $this->referencia($explanada, 'Bancas metálicas. Cantidad por confirmar.');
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

    private function actualizarNumeracionAlta(Espacio $grupo): void
    {
        $aulas = $grupo->hijos()->where('tipo_espacio', 'Aula')->where('piso', 'Planta alta')
            ->lockForUpdate()->get()->keyBy('nombre_espacio');
        if ($aulas->isEmpty()) {
            return;
        }

        $anteriores = array_map(fn (int $numero): string => 'Aula '.$numero, range(1, 17));
        if (! $aulas->hasAny(array_slice($anteriores, 0, 10))) {
            return;
        }
        if ($aulas->count() !== 17 || ! $aulas->has($anteriores)) {
            throw new \RuntimeException('Revisa la numeración de la planta alta de Docencia 1 antes de actualizar las aulas.');
        }

        foreach (range(17, 1) as $numero) {
            $aulas->get('Aula '.$numero)->update(['nombre_espacio' => 'Aula '.($numero + 10)]);
        }
    }

    /** @return list<Espacio> */
    private function aulas(Edificio $edificio, Espacio $padre, int $cantidad, string $piso, int $inicio = 1): array
    {
        $aulas = $this->espaciosNumerados($edificio, $padre, 'Aula', 'Aula', $cantidad, $piso, $inicio);
        foreach ($aulas as $aula) {
            $this->cantidades($aula, [
                'Mesas dobles' => 18,
                'Sillas de estudiantes' => 36,
                'Escritorio docente' => 1,
                'Silla docente' => 1,
            ], 'Mobiliario estimado para unos 35 estudiantes. 18 mesas dobles y 36 sillas para estudiantes. Un escritorio y una silla para el docente.');
        }

        return $aulas;
    }

    /** @return list<Espacio> */
    private function espaciosNumerados(Edificio $edificio, Espacio $padre, string $nombre, string $tipo, int $cantidad, string $piso, int $inicio = 1): array
    {
        $espacios = [];
        for ($indice = $inicio; $indice < $inicio + $cantidad; $indice++) {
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
                'estado' => 'por_verificar',
                'created_at' => $ahora,
                'updated_at' => $ahora,
            ];
        }

        // No sobrescribir el estado, las series o las notas capturadas por el personal.
        $existentes = DB::table('bienes_espacio')
            ->whereIn('codigo_inventario', array_column($filas, 'codigo_inventario'))
            ->get()->keyBy('codigo_inventario');
        $pendientes = [];
        foreach ($filas as $fila) {
            $actual = $existentes->get($fila['codigo_inventario']);
            if ($actual === null) {
                $pendientes[] = $fila;
            } elseif ((int) $actual->id_espacio !== (int) $fila['id_espacio'] || $actual->nombre !== $fila['nombre']) {
                throw new \RuntimeException('Revisar código de inventario ya ocupado: '.$fila['codigo_inventario']);
            }
        }
        foreach (array_chunk($pendientes, 50) as $lote) {
            DB::table('bienes_espacio')->insert($lote);
        }
    }
}
