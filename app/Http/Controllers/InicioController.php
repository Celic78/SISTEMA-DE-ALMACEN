<?php

namespace App\Http\Controllers;

use App\Models\BitacoraSistema;
use App\Models\Material;
use App\Models\MovimientoMaterial;
use App\Models\OrdenTrabajo;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InicioController extends Controller
{
    public function show(Request $request): View
    {
        $usuario = $request->user();

        $datos = match ($usuario->email_tipo) {
            'coordinador' => $this->coordinacion(),
            'tecnico' => $this->tecnico($usuario),
            'almacen' => $this->almacen(),
            default => $this->reportes($usuario),
        };

        return view('inicio', $datos);
    }

    /** @return array<string, mixed> */
    private function coordinacion(): array
    {
        $avisos = DB::table('avisos_mantenimiento')->where('fecha', '>=', now());
        $ordenes = OrdenTrabajo::whereHas('solicitud');
        $solicitudes = Solicitud::query()->whereNull('id_solicitud_padre');

        $inicioDia = now('America/Mexico_City')->startOfDay()->setTimezone(config('app.timezone'));
        $finDia = $inicioDia->copy()->addDay();
        $rutaIncidenciasHoy = route('coordinacion.reportes-incidencias', [
            'periodo' => 'dia',
            'fecha' => $inicioDia->copy()->setTimezone('America/Mexico_City')->toDateString(),
        ]);

        $incidencias = (clone $solicitudes)
            ->where('created_at', '>=', $inicioDia)
            ->where('created_at', '<', $finDia)
            ->with('ordenTrabajo')
            ->latest('id_solicitud')
            ->limit(5)
            ->get()
            ->map(fn (Solicitud $solicitud): array => [
                'texto' => 'FOL-'.now()->format('Y').'-'.str_pad((string) $solicitud->getKey(), 4, '0', STR_PAD_LEFT).' · '.$solicitud->descripcion_falla,
                'fecha' => $solicitud->created_at,
                'url' => $solicitud->ordenTrabajo
                    ? route('coordinacion.index').'#orden-'.$solicitud->ordenTrabajo->getKey()
                    : route('coordinacion.index', ['estado' => 'nuevas']),
            ]);

        $proximosAvisos = (clone $avisos)->orderBy('fecha')->limit(5)->get()
            ->map(fn (object $aviso): array => [
                'texto' => $aviso->titulo,
                'fecha' => Carbon::parse($aviso->fecha),
                'url' => route('coordinacion.avisos.index'),
            ]);

        return [
            'subtitulo' => 'Resumen de coordinación',
            'indicadores' => [
                ['etiqueta' => 'Incidencias nuevas', 'cantidad' => (clone $ordenes)->where('estado', 'abierta')->count(), 'url' => route('coordinacion.index', ['estado' => 'nuevas']), 'icono' => '!', 'color' => 'teal'],
                ['etiqueta' => 'Órdenes en proceso', 'cantidad' => (clone $ordenes)->whereIn('estado', ['en_proceso', 'en_espera', 'en_pruebas'])->count(), 'url' => route('coordinacion.index', ['estado' => 'proceso']), 'icono' => '↻', 'color' => 'blue'],
                ['etiqueta' => 'Mantenimientos programados', 'cantidad' => (clone $avisos)->count(), 'url' => route('coordinacion.avisos.index'), 'icono' => '▦', 'color' => 'green'],
            ],
            'secciones' => [
                [
                    'titulo' => 'Incidencias del día',
                    'accion' => 'Ver incidencias',
                    'url' => $rutaIncidenciasHoy,
                    'vacio' => 'No hay incidencias registradas hoy.',
                    'filas' => $incidencias,
                ],
                [
                    'titulo' => 'Próximos mantenimientos',
                    'accion' => 'Ver calendario',
                    'url' => route('coordinacion.avisos.index'),
                    'vacio' => 'No hay mantenimientos próximos.',
                    'filas' => $proximosAvisos,
                ],
            ],
            'accesos' => [
                ['titulo' => 'Inventario', 'url' => route('coordinacion.inventario'), 'icono' => '▦'],
                ['titulo' => 'Cuadrillas', 'url' => route('coordinacion.cuadrillas'), 'icono' => '♧'],
                ['titulo' => 'Entradas / Salidas', 'url' => route('coordinacion.movimientos'), 'icono' => '↔'],
                ['titulo' => 'Nuevo reporte', 'url' => route('reportes.create'), 'icono' => '+'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function tecnico(User $usuario): array
    {
        $ordenes = OrdenTrabajo::asignadasA((int) $usuario->getKey());
        $estadosProceso = ['en_proceso', 'en_espera', 'en_pruebas'];
        $estadosTerminados = ['resuelta', 'concluida', 'cerrada'];
        $trabajos = (clone $ordenes)->with('solicitud')->latest('updated_at')->latest('id_orden')->limit(5)->get()
            ->map(fn (OrdenTrabajo $orden): array => [
                'texto' => 'Orden #'.$orden->getKey().' · '.($orden->solicitud?->descripcion_falla ?? 'Orden de trabajo'),
                'fecha' => $orden->updated_at,
                'url' => route('cuadrillas.index', [
                    'estado' => in_array($orden->estado, $estadosTerminados, true)
                        ? 'terminadas'
                        : (in_array($orden->estado, $estadosProceso, true) ? 'proceso' : 'asignadas'),
                ]).'#orden-'.$orden->getKey(),
            ]);

        return [
            'subtitulo' => 'Resumen de trabajo técnico',
            'indicadores' => [
                ['etiqueta' => 'Órdenes asignadas', 'cantidad' => (clone $ordenes)->whereIn('estado', ['asignada', 'aprobada', 'requiere_aprobacion'])->count(), 'url' => route('cuadrillas.index'), 'icono' => '▤', 'color' => 'teal'],
                ['etiqueta' => 'Trabajos en proceso', 'cantidad' => (clone $ordenes)->whereIn('estado', $estadosProceso)->count(), 'url' => route('cuadrillas.index', ['estado' => 'proceso']), 'icono' => '↻', 'color' => 'blue'],
                ['etiqueta' => 'Trabajos terminados', 'cantidad' => (clone $ordenes)->whereIn('estado', $estadosTerminados)->count(), 'url' => route('cuadrillas.index', ['estado' => 'terminadas']), 'icono' => '✓', 'color' => 'green'],
            ],
            'secciones' => [[
                'titulo' => 'Actividad de mis órdenes',
                'accion' => 'Ver órdenes',
                'url' => route('cuadrillas.index'),
                'vacio' => 'Todavía no tienes órdenes asignadas.',
                'filas' => $trabajos,
            ]],
            'accesos' => [
                ['titulo' => 'Órdenes asignadas', 'url' => route('cuadrillas.index'), 'icono' => '▤'],
                ['titulo' => 'Proceso de trabajo', 'url' => route('cuadrillas.index', ['estado' => 'proceso']), 'icono' => '↻'],
                ['titulo' => 'Nuevo reporte', 'url' => route('reportes.create'), 'icono' => '+'],
                ['titulo' => 'Mis reportes', 'url' => route('reportes.index'), 'icono' => '▧'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function almacen(): array
    {
        $requisiciones = BitacoraSistema::requisiciones()
            ->where(fn ($query) => $query->whereNull('descripcion->estado_requisicion')
                ->orWhereIn('descripcion->estado_requisicion', ['pendiente', 'aprobada']));

        $pendientes = (clone $requisiciones)->with('usuario')->latest('id_bitacora')->limit(5)->get()
            ->map(function (BitacoraSistema $registro): array {
                $datos = json_decode((string) $registro->descripcion, true) ?? [];

                return [
                    'texto' => 'Requisición #'.$registro->getKey().' · '.($datos['tecnico'] ?? $registro->usuario?->name ?? 'Solicitud de material'),
                    'fecha' => $registro->fecha,
                    'url' => route('almacen.requisiciones', ['vista' => 'pendientes']),
                ];
            });

        return [
            'subtitulo' => 'Resumen de almacén',
            'indicadores' => [
                ['etiqueta' => 'Materiales en catálogo', 'cantidad' => Material::count(), 'url' => route('almacen.index'), 'icono' => '▦', 'color' => 'teal'],
                ['etiqueta' => 'Materiales agotados', 'cantidad' => Material::whereDoesntHave('existencia', fn ($consulta) => $consulta->where('cantidad_disponible', '>', 0))->count(), 'url' => route('almacen.index', ['stock' => 'agotado']), 'icono' => '!', 'color' => 'blue'],
                ['etiqueta' => 'Requisiciones pendientes', 'cantidad' => (clone $requisiciones)->count(), 'url' => route('almacen.requisiciones', ['vista' => 'pendientes']), 'icono' => '▤', 'color' => 'green'],
            ],
            'secciones' => [
                [
                    'titulo' => 'Movimientos recientes',
                    'accion' => 'Ver movimientos',
                    'url' => route('almacen.movimientos'),
                    'vacio' => 'Aún no hay movimientos de material.',
                    'filas' => MovimientoMaterial::with('material')->latest('fecha_movimiento')->latest('id_movimiento')->limit(5)->get()
                        ->map(fn (MovimientoMaterial $movimiento): array => [
                            'texto' => ucfirst($movimiento->tipo_movimiento).' · '.($movimiento->material?->nombre_material ?? 'Material'),
                            'fecha' => $movimiento->fecha_movimiento,
                            'url' => route('almacen.movimientos'),
                        ]),
                ],
                [
                    'titulo' => 'Requisiciones por atender',
                    'accion' => 'Ver requisiciones',
                    'url' => route('almacen.requisiciones', ['vista' => 'pendientes']),
                    'vacio' => 'No hay requisiciones pendientes.',
                    'filas' => $pendientes,
                ],
            ],
            'accesos' => [
                ['titulo' => 'Inventario', 'url' => route('almacen.index'), 'icono' => '▦'],
                ['titulo' => 'Requisiciones', 'url' => route('almacen.requisiciones', ['vista' => 'pendientes']), 'icono' => '▤'],
                ['titulo' => 'Historial de movimientos', 'url' => route('almacen.movimientos'), 'icono' => '↔'],
                ['titulo' => 'Nuevo reporte', 'url' => route('reportes.create'), 'icono' => '+'],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function reportes(User $usuario): array
    {
        $reportes = $usuario->solicitudes();
        $estadosCerrados = ['resuelta', 'cerrada', 'concluida', 'cancelada', 'cancelada_duplicada', 'rechazada'];
        $abiertos = (clone $reportes)->whereNotIn('estado', $estadosCerrados);
        $recientes = (clone $reportes)->latest('updated_at')->latest('id_solicitud')->limit(5)->get()
            ->map(fn (Solicitud $solicitud): array => [
                'texto' => 'FOL-'.($solicitud->created_at?->format('Y') ?? now()->format('Y')).'-'.str_pad((string) $solicitud->getKey(), 4, '0', STR_PAD_LEFT).' · '.$solicitud->descripcion_falla,
                'fecha' => $solicitud->updated_at,
                'url' => route('reportes.index'),
            ]);

        return [
            'subtitulo' => 'Tus reportes y su seguimiento',
            'indicadores' => [
                ['etiqueta' => 'Mis reportes', 'cantidad' => (clone $reportes)->count(), 'url' => route('reportes.index'), 'icono' => '▧', 'color' => 'teal'],
                ['etiqueta' => 'Reportes abiertos', 'cantidad' => (clone $abiertos)->count(), 'url' => route('reportes.index'), 'icono' => '↻', 'color' => 'blue'],
                ['etiqueta' => 'Reportes finalizados', 'cantidad' => (clone $reportes)->whereIn('estado', $estadosCerrados)->count(), 'url' => route('reportes.index'), 'icono' => '✓', 'color' => 'green'],
            ],
            'secciones' => [[
                'titulo' => 'Actividad de mis reportes',
                'accion' => 'Ver mis reportes',
                'url' => route('reportes.index'),
                'vacio' => 'Aún no has creado reportes.',
                'filas' => $recientes,
            ]],
            'accesos' => [
                ['titulo' => 'Nuevo reporte', 'url' => route('reportes.create'), 'icono' => '+'],
                ['titulo' => 'Mis reportes', 'url' => route('reportes.index'), 'icono' => '▧'],
                ['titulo' => 'Mi perfil', 'url' => route('perfil.show'), 'icono' => '◉'],
            ],
        ];
    }
}
