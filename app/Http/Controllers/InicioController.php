<?php

namespace App\Http\Controllers;

use App\Models\BitacoraSistema;
use App\Models\Material;
use App\Models\MovimientoMaterial;
use App\Models\OrdenTrabajo;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InicioController extends Controller
{
    public function show(Request $request): View
    {
        $usuario = $request->user();
        $accesos = $this->accesos($usuario);
        $seleccion = array_values(array_intersect(
            $usuario->accesos_inicio ?? array_slice(array_keys($accesos), 0, 3),
            array_keys($accesos),
        ));

        $resumen = match ($usuario->email_tipo) {
            'coordinador' => $this->coordinacion(),
            'tecnico' => $this->tecnico($usuario),
            'almacen' => $this->almacen(),
            default => $this->reportes($usuario),
        };

        return view('inicio', $resumen + compact('accesos', 'seleccion'));
    }

    public function update(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        $accesos = $this->accesos($usuario);
        $datos = $request->validate([
            'accesos' => ['sometimes', 'array', 'list', 'max:'.count($accesos)],
            'accesos.*' => ['nullable', 'string', 'distinct', Rule::in(array_keys($accesos))],
        ]);

        $usuario->accesos_inicio = array_values(array_filter($datos['accesos'] ?? []));
        $usuario->save();

        return redirect()->route('dashboard')->with('status', 'Accesos rápidos guardados.');
    }

    /** @return array<string, array{0: string, 1: string, 2?: array<string, string>}> */
    private function accesos(User $usuario): array
    {
        $modulos = match ($usuario->email_tipo) {
            'coordinador' => [
                'coordinacion.inventario' => ['Inventario', 'coordinacion.inventario'],
                'coordinacion.cuadrillas' => ['Cuadrillas', 'coordinacion.cuadrillas'],
                'coordinacion.index' => ['Incidencias', 'coordinacion.index'],
                'coordinacion.reportes-incidencias' => ['Reportes de incidencias', 'coordinacion.reportes-incidencias'],
                'coordinacion.actividad' => ['Actividad del sistema', 'coordinacion.actividad'],
                'coordinacion.registros' => ['Perfiles', 'coordinacion.registros'],
                'coordinacion.ubicaciones' => ['Edificios y espacios', 'coordinacion.ubicaciones'],
                'coordinacion.avisos.index' => ['Avisos de mantenimiento', 'coordinacion.avisos.index'],
                'coordinacion.movimientos' => ['Entradas y salidas', 'coordinacion.movimientos'],
                'coordinacion.requisiciones' => ['Requisiciones', 'coordinacion.requisiciones'],
                'coordinacion.historial' => ['Historial', 'coordinacion.historial'],
            ],
            'tecnico' => [
                'cuadrillas.index' => ['Órdenes asignadas', 'cuadrillas.index'],
                'cuadrillas.proceso' => ['Proceso de trabajo', 'cuadrillas.index', ['estado' => 'proceso']],
                'cuadrillas.terminadas' => ['Trabajos terminados', 'cuadrillas.index', ['estado' => 'terminadas']],
            ],
            'almacen' => [
                'almacen.index' => ['Inventario', 'almacen.index'],
                'almacen.requisiciones' => ['Requisiciones', 'almacen.requisiciones'],
                'almacen.movimientos' => ['Historial de movimientos', 'almacen.movimientos'],
            ],
            default => [],
        };

        return $modulos + [
            'reportes.create' => ['Nuevo reporte', 'reportes.create'],
            'reportes.index' => ['Mis reportes', 'reportes.index'],
            'perfil.show' => ['Mi perfil', 'perfil.show'],
        ];
    }

    private function coordinacion(): array
    {
        $avisos = DB::table('avisos_mantenimiento')->where('fecha', '>=', now());
        $ordenes = OrdenTrabajo::whereHas('solicitud');

        return [
            'subtitulo' => 'Resumen de coordinación',
            'indicadores' => [
                ['Incidencias nuevas', (clone $ordenes)->where('estado', 'abierta')->count(), route('coordinacion.index', ['estado' => 'nuevas'])],
                ['Órdenes en proceso', (clone $ordenes)->whereIn('estado', ['en_proceso', 'en_espera', 'en_pruebas'])->count(), route('coordinacion.index', ['estado' => 'proceso'])],
                ['Mantenimientos programados', (clone $avisos)->count(), route('coordinacion.avisos.index')],
            ],
            'actividad' => BitacoraSistema::latest('fecha')->latest('id_bitacora')->limit(5)->get()
                ->map(fn (BitacoraSistema $registro) => [str($registro->accion)->replace(['_', '.'], ' ')->lower()->ucfirst(), $registro->fecha, route('coordinacion.actividad')]),
            'pendientesTitulo' => 'Próximos mantenimientos',
            'pendientes' => $avisos->orderBy('fecha')->limit(5)->get()
                ->map(fn (object $aviso) => [$aviso->titulo, Carbon::parse($aviso->fecha), route('coordinacion.avisos.index')]),
        ];
    }

    private function tecnico(User $usuario): array
    {
        $ordenes = OrdenTrabajo::asignadasA($usuario->id);
        $grupos = [
            ['Órdenes asignadas', ['asignada', 'aprobada', 'requiere_aprobacion'], null],
            ['Trabajos en proceso', ['en_proceso', 'en_espera', 'en_pruebas'], 'proceso'],
            ['Trabajos terminados', ['resuelta', 'concluida', 'cerrada'], 'terminadas'],
        ];

        $fila = function (OrdenTrabajo $orden) use ($grupos): array {
            foreach ($grupos as [, $estados, $filtro]) {
                if (in_array($orden->estado, $estados, true)) {
                    return [
                        'Orden #'.$orden->getKey().' · '.($orden->solicitud?->descripcion_falla ?? 'Orden de trabajo'),
                        $orden->updated_at,
                        route('cuadrillas.index', $filtro ? ['estado' => $filtro] : []).'#orden-'.$orden->getKey(),
                    ];
                }
            }

            return [];
        };

        return [
            'subtitulo' => 'Resumen de trabajo técnico',
            'indicadores' => array_map(fn (array $grupo) => [
                $grupo[0],
                (clone $ordenes)->whereIn('estado', $grupo[1])->count(),
                route('cuadrillas.index', $grupo[2] ? ['estado' => $grupo[2]] : []),
            ], $grupos),
            'actividad' => (clone $ordenes)->whereIn('estado', array_merge(...array_column($grupos, 1)))
                ->with('solicitud')->latest('updated_at')->latest('id_orden')->limit(5)->get()->map($fila),
            'pendientesTitulo' => 'Órdenes por atender',
            'pendientes' => $ordenes->whereIn('estado', ['asignada', 'aprobada'])
                ->with('solicitud')->latest('id_orden')->limit(5)->get()->map($fila),
        ];
    }

    private function almacen(): array
    {
        $requisiciones = BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')
            ->where(fn ($consulta) => $consulta->whereNull('descripcion->estado_requisicion')
                ->orWhere('descripcion->estado_requisicion', 'pendiente'));

        return [
            'subtitulo' => 'Resumen de almacén',
            'indicadores' => [
                ['Materiales en catálogo', Material::count(), route('almacen.index')],
                ['Materiales agotados', Material::whereDoesntHave('existencia', fn ($q) => $q->where('cantidad_disponible', '>', 0))->count(), route('almacen.index', ['stock' => 'agotado'])],
                ['Requisiciones pendientes', (clone $requisiciones)->count(), route('almacen.requisiciones')],
            ],
            'actividad' => MovimientoMaterial::with('material')->latest('fecha_movimiento')->latest('id_movimiento')->limit(5)->get()
                ->map(fn (MovimientoMaterial $movimiento) => [
                    ucfirst($movimiento->tipo_movimiento).' · '.($movimiento->material?->nombre_material ?? 'Material'),
                    $movimiento->fecha_movimiento,
                    route('almacen.movimientos'),
                ]),
            'pendientesTitulo' => 'Requisiciones por atender',
            'pendientes' => $requisiciones->latest('fecha')->latest('id_bitacora')->limit(5)->get()
                ->map(fn (BitacoraSistema $registro) => ['Requisición #'.$registro->getKey(), $registro->fecha, route('almacen.requisiciones')]),
        ];
    }

    private function reportes(User $usuario): array
    {
        $reportes = $usuario->solicitudes();
        $cerrados = ['resuelta', 'cerrada', 'concluida', 'cancelada', 'cancelada_duplicada', 'rechazada'];
        $abiertos = (clone $reportes)->whereNotIn('estado', $cerrados);
        $ruta = route('reportes.index');
        $fila = fn ($reporte) => [$reporte->descripcion_falla, $reporte->updated_at, $ruta];

        return [
            'subtitulo' => $usuario->email_tipo === 'profesor' ? 'Resumen de reportes docentes' : 'Resumen de reportes de personal',
            'indicadores' => [
                ['Mis reportes', (clone $reportes)->count(), $ruta],
                ['Reportes abiertos', (clone $abiertos)->count(), $ruta],
                ['Reportes finalizados', (clone $reportes)->whereIn('estado', $cerrados)->count(), $ruta],
            ],
            'actividad' => $reportes->latest('updated_at')->latest('id_solicitud')->limit(5)->get()->map($fila),
            'pendientesTitulo' => 'Reportes abiertos',
            'pendientes' => $abiertos->latest('id_solicitud')->limit(5)->get()->map($fila),
        ];
    }
}
