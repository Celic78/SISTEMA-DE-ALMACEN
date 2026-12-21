<?php

namespace App\Controllers;

use App\Exceptions\ApprovalRequiredException;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Models\BitacoraSistema;
use App\Models\Existencia;
use App\Models\Material;
use App\Models\MovimientoMaterial;
use App\Models\OrdenTrabajo;
use App\Models\SeccionAlmacen;
use App\Models\User;
use App\Services\AlmacenService;
use App\Services\ExportacionCsvService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AlmacenController extends Controller
{
    public function __construct(
        protected ?AlmacenService $almacenService = null
    ) {
        $this->almacenService ??= app(AlmacenService::class);
    }

    /**
     * Muestra el catálogo de inventario, control de existencias y alertas de stock mínimo.
     */
    public function inventario(Request $request): View|JsonResponse
    {
        $filtro = $request->query('buscar');
        $busqueda = is_string($filtro) ? mb_substr(trim($filtro), 0, 100) : '';
        $idSeccion = $request->input('id_seccion');
        $filtroStock = $request->query('stock', $request->boolean('bajo_stock') ? 'bajo' : '');
        $stock = in_array($filtroStock, ['bajo', 'disponible', 'agotado'], true) ? $filtroStock : '';
        $claveCategoria = $request->query('categoria');
        abort_unless($claveCategoria === null || (is_string($claveCategoria) && isset(SeccionAlmacen::CATEGORIAS[$claveCategoria])), 404);
        $categoria = SeccionAlmacen::CATEGORIAS[$claveCategoria] ?? null;
        $secciones = SeccionAlmacen::withCount('materiales')->get();
        $seccionActual = $categoria ? $secciones->firstWhere('nombre_seccion', $categoria['nombre']) : null;

        $query = Material::with(['seccion', 'existencia'])
            ->withExists('movimientos')
            ->when($categoria, fn ($q) => $q->where('id_seccion', $seccionActual?->getKey() ?? 0),
                fn ($q) => $q->when($idSeccion, fn ($q, $sec) => $q->where('id_seccion', $sec)))
            ->when($stock === 'bajo', fn ($q) => $q->whereHas('existencia', fn ($sub) => $sub->whereColumn('cantidad_disponible', '<=', 'stock_minimo')))
            ->when($stock === 'disponible', fn ($q) => $q->whereHas('existencia', fn ($sub) => $sub->whereColumn('cantidad_disponible', '>', 'stock_minimo')))
            ->when($stock === 'agotado', fn ($q) => $q->whereDoesntHave('existencia', fn ($sub) => $sub->where('cantidad_disponible', '>', 0)))
            ->buscar($busqueda)
            ->orderBy('id_seccion')
            ->orderBy('nombre_material');

        $materiales = $query->paginate(20)->withQueryString();

        // Cálculo de alertas de inventario y stock crítico
        $totalMateriales = Material::count();
        $totalSecciones = SeccionAlmacen::count();
        $itemsBajoStock = Existencia::whereColumn('cantidad_disponible', '<=', 'stock_minimo')->count();
        $itemsAgotados = Existencia::where('cantidad_disponible', '<=', 0)->count();

        $metricas = [
            'total_materiales' => $totalMateriales,
            'total_secciones' => $totalSecciones,
            'alertas_bajo_stock' => $itemsBajoStock,
            'items_agotados' => $itemsAgotados,
            'nivel_abastecimiento' => $totalMateriales > 0 ? round((($totalMateriales - $itemsBajoStock) / $totalMateriales) * 100, 1) : 100,
        ];

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'metricas' => $metricas,
                'secciones' => $secciones,
                'materiales' => $materiales,
            ]);
        }

        return view('almacen.inventario', [
            'materiales' => $materiales,
            'secciones' => $secciones,
            'metricasAlmacen' => $metricas,
            'categoria' => $categoria,
            'seccionActual' => $seccionActual,
            'busqueda' => $busqueda,
            'stock' => $stock,
            'esCoordinacion' => $request->routeIs('coordinacion.inventario'),
        ]);
    }

    public function movimientos(Request $request, ExportacionCsvService $csv): View|StreamedResponse
    {
        $esCoordinacion = $request->routeIs('coordinacion.movimientos');
        $hoy = today('America/Mexico_City');
        $filtros = $request->validate([
            'periodo' => ['nullable', 'in:todos,dia,semana,mes,anio'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'semana' => ['nullable', 'date_format:Y-m-d'],
            'mes' => ['nullable', 'integer', 'between:1,12'],
            'anio' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);
        $periodo = $filtros['periodo'] ?? ($request->integer('requisicion') > 0 || $request->integer('orden') > 0 ? 'todos' : 'dia');
        $fecha = Carbon::parse($filtros['fecha'] ?? $hoy->toDateString(), 'America/Mexico_City');
        if (in_array($periodo, ['mes', 'anio'], true) && isset($filtros['anio'])) {
            $fecha = $fecha->copy()->setDate((int) $filtros['anio'], $periodo === 'mes' ? (int) ($filtros['mes'] ?? $hoy->month) : 1, 1);
        }

        if ($periodo === 'semana' && isset($filtros['semana'])) {
            $fecha = Carbon::parse($filtros['semana'], 'America/Mexico_City');
        }

        $lunesSeleccionado = ($periodo === 'semana' ? $fecha : $hoy)->copy()->startOfWeek(Carbon::MONDAY);
        $primerLunes = $hoy->copy()->subYear()->startOfYear()->startOfWeek(Carbon::MONDAY);
        if ($lunesSeleccionado->lt($primerLunes)) {
            $primerLunes = $lunesSeleccionado->copy();
        }
        $ultimoLunes = $hoy->copy()->endOfYear()->startOfWeek(Carbon::MONDAY);
        if ($lunesSeleccionado->gt($ultimoLunes)) {
            $ultimoLunes = $lunesSeleccionado->copy();
        }

        $inicio = match ($periodo) {
            'semana' => $fecha->copy()->startOfWeek(Carbon::MONDAY),
            'mes' => $fecha->copy()->startOfMonth(),
            'anio' => $fecha->copy()->startOfYear(),
            default => $fecha->copy(),
        };
        $fin = match ($periodo) {
            'semana' => $inicio->copy()->addDays(5),
            'mes' => $inicio->copy()->endOfMonth(),
            'anio' => $inicio->copy()->endOfYear(),
            default => $inicio->copy(),
        };

        $tipo = $request->validate(['tipo' => ['nullable', 'in:todos,entrada,salida,prestamos']])['tipo'] ?? 'todos';
        $formato = $request->validate(['formato' => ['nullable', 'in:excel,pdf']])['formato'] ?? null;
        $fechas = $request->validate([
            'fecha_desde' => ['nullable', 'date_format:Y-m-d'],
            'fecha_hasta' => ['nullable', 'date_format:Y-m-d', ...($request->filled('fecha_desde') ? ['after_or_equal:fecha_desde'] : [])],
        ]);
        $fechaDesde = $fechas['fecha_desde'] ?? null;
        $fechaHasta = $fechas['fecha_hasta'] ?? null;
        $filtro = $request->query('buscar');
        $buscar = is_string($filtro) ? mb_substr(trim($filtro), 0, 100) : '';
        $orden = $request->integer('orden');
        $requisicion = $request->integer('requisicion');
        $idsSalida = [];
        if ($requisicion > 0) {
            $registro = BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')->findOrFail($requisicion);
            $detalle = json_decode($registro->descripcion, true, flags: JSON_THROW_ON_ERROR);
            $idsSalida = $detalle['id_movimientos_salida'] ?? [];
            abort_if($idsSalida === [], 404);
            $orden = (int) $detalle['id_orden'];
        }

        $consultaMovimientos = MovimientoMaterial::with(['material', 'usuarioAlmacen'])
            ->when($requisicion > 0, fn ($query) => $query->whereKey($idsSalida))
            ->when($orden > 0, fn ($query) => $query->where('id_orden', $orden))
            ->when($buscar !== '', function ($query) use ($buscar): void {
                $materiales = Material::query()->buscar($buscar)->select('id_material');
                $query->whereIn('id_material', $materiales);
            })
            ->when($periodo !== 'todos' && ! $fechaDesde && ! $fechaHasta, fn ($query) => $query
                ->where('fecha_movimiento', '>=', $inicio->copy()->setTimezone(config('app.timezone')))
                ->where('fecha_movimiento', '<', $fin->copy()->startOfDay()->addDay()->setTimezone(config('app.timezone'))))
            ->when($fechaDesde, fn ($query) => $query->where('fecha_movimiento', '>=',
                Carbon::parse($fechaDesde, 'America/Mexico_City')->setTimezone(config('app.timezone'))))
            ->when($fechaHasta, fn ($query) => $query->where('fecha_movimiento', '<',
                Carbon::parse($fechaHasta, 'America/Mexico_City')->addDay()->setTimezone(config('app.timezone'))))
            ->when(in_array($tipo, ['entrada', 'salida'], true), fn ($query) => $query->where('tipo_movimiento', $tipo))
            ->when($tipo === 'prestamos', fn ($query) => $query->where('tipo_movimiento', 'salida')->where('clase_salida', 'prestamo'))
            ->latest('fecha_movimiento')
            ->latest('id_movimiento');

        if ($formato !== null) {
            $registros = $consultaMovimientos->get();
            $ordenes = $registros->pluck('id_orden')->filter()->unique()->values();
            $porMovimiento = [];
            $receptores = [];
            foreach (BitacoraSistema::requisiciones()->with('usuario')
                ->whereIn('descripcion->id_orden', $ordenes->merge($ordenes->map(fn ($id): string => (string) $id)))
                ->get() as $registro) {
                $detalle = json_decode($registro->descripcion, true, flags: JSON_THROW_ON_ERROR);
                $detalle['solicitante'] = $registro->usuario?->name;
                $receptores[] = $detalle['id_tecnico_responsable_entrega'] ?? null;
                foreach (array_merge($detalle['id_movimientos_salida'] ?? [], $detalle['id_movimientos_reintegro'] ?? []) as $id) {
                    $porMovimiento[$id] = $detalle;
                }
            }
            $nombres = User::whereKey(array_filter($receptores))->pluck('name', 'id');
            $encabezados = ['Movimiento', 'Fecha', 'Orden', 'Tipo', 'Material', 'Cantidad', 'Unidad', 'Motivo', 'Solicitó', 'Registró', 'Recibió', 'Recolección', 'Fecha de entrega', 'Estado de devolución'];
            $filas = $registros->map(function (MovimientoMaterial $movimiento) use ($porMovimiento, $nombres): array {
                $detalle = $porMovimiento[$movimiento->getKey()] ?? [];
                $estado = $detalle['estado_requisicion'] ?? null;
                $recibe = $nombres->get($detalle['id_tecnico_responsable_entrega'] ?? null);

                return [
                    'MOV-'.$movimiento->getKey(),
                    $movimiento->fecha_movimiento?->copy()->setTimezone(AlmacenService::ZONA_RECOLECCION)->format('d/m/Y H:i'),
                    $movimiento->id_orden ? 'OT-'.$movimiento->id_orden : null,
                    $movimiento->clase_salida === 'reposicion' ? 'Reposición' : ($movimiento->clase_salida === 'prestamo' ? 'Préstamo' : ucfirst($movimiento->tipo_movimiento)),
                    $movimiento->material?->nombre_material,
                    $movimiento->cantidad,
                    $movimiento->material?->unidad_medida,
                    $movimiento->motivo ?? $detalle['motivo_cancelacion'] ?? null,
                    $detalle['solicitante'] ?? null,
                    $movimiento->usuarioAlmacen?->name,
                    $movimiento->prestado_a ?? $recibe,
                    BitacoraSistema::ESTADOS_REQUISICION[$estado] ?? null,
                    isset($detalle['fecha_entrega']) ? Carbon::parse($detalle['fecha_entrega'])->setTimezone(AlmacenService::ZONA_RECOLECCION)->format('d/m/Y H:i') : null,
                    $movimiento->devuelto_en ? 'Devuelto '.$movimiento->devuelto_en->copy()->setTimezone(AlmacenService::ZONA_RECOLECCION)->format('d/m/Y H:i') : ($movimiento->no_devuelto_en ? 'No devuelto' : ($movimiento->clase_salida === 'prestamo' ? 'Pendiente de devolución' : '—')),
                ];
            })->all();
            $etiquetaPeriodo = $periodo === 'todos'
                ? 'Todo el historial'
                : $inicio->format('d/m/Y').' al '.$fin->format('d/m/Y');
            if ($fechaDesde || $fechaHasta) {
                $etiquetaPeriodo = ($fechaDesde ? Carbon::parse($fechaDesde)->format('d/m/Y') : 'Inicio')
                    .' al '.($fechaHasta ? Carbon::parse($fechaHasta)->format('d/m/Y') : 'Actualidad');
            }
            $titulo = 'Entradas y salidas · '.$etiquetaPeriodo;

            if ($formato === 'excel') {
                return $csv->descargar('movimientos-almacen-'.$inicio->format('Ymd').'.csv', $encabezados, $filas);
            }

            return view('reportes.exportar-print', [
                'titulo' => $titulo,
                'encabezados' => $encabezados,
                'filas' => $filas,
                'generadoPor' => $request->user()->name,
            ]);
        }

        $movimientos = $consultaMovimientos->paginate(20)->withQueryString();

        return view('almacen.movimientos', compact('movimientos', 'tipo', 'esCoordinacion', 'buscar', 'periodo', 'fecha', 'inicio', 'fin', 'hoy', 'lunesSeleccionado', 'primerLunes', 'ultimoLunes', 'orden', 'requisicion', 'fechaDesde', 'fechaHasta'));
    }

    public function operacion(Request $request, Material $material, string $tipo): View
    {
        $material->load(['seccion', 'existencia']);
        $prestamo = $tipo === 'salida' && $material->esHerramienta();
        $titulo = $tipo === 'entrada' ? 'Agregar existencias' : ($prestamo ? 'Préstamo' : 'Reposición');
        $categoria = $request->query('categoria');
        $volver = is_string($categoria) && isset(SeccionAlmacen::CATEGORIAS[$categoria])
            ? ['categoria' => $categoria]
            : [];

        $esCoordinacion = $request->routeIs('coordinacion.material.operacion');
        $rutaInventario = $esCoordinacion ? 'coordinacion.inventario' : 'almacen.index';
        $rutaRegistro = match ([$esCoordinacion, $tipo]) {
            [true, 'entrada'] => 'coordinacion.material.entrada',
            [true, 'salida'] => 'coordinacion.material.salida',
            [false, 'entrada'] => 'almacen.entrada',
            default => 'almacen.material.salida',
        };

        return view('almacen.operacion', compact('material', 'prestamo', 'titulo', 'volver', 'rutaInventario', 'rutaRegistro'));
    }

    public function agregarMaterial(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'nombre_material' => ['required', 'string', 'max:255'],
            'id_seccion' => ['required', 'integer', 'exists:secciones_almacen,id_seccion'],
            'unidad_medida' => ['required', 'string', 'max:50'],
        ]);

        DB::transaction(function () use ($datos): void {
            Material::create($datos)->existencia()->create([
                'cantidad_disponible' => 0,
                'stock_minimo' => 0,
            ]);
        });

        return back()->with('status', 'Material agregado.');
    }

    public function entrada(Request $request, Material $material): RedirectResponse
    {
        $datos = $request->validate([
            'cantidad' => ['required', 'numeric', 'min:0.01', 'max:999999'],
            'motivo' => ['required', 'string', 'max:250'],
        ]);
        $this->almacenService->registrarEntradaStock($material->getKey(), (float) $datos['cantidad'], $request->user(), $datos['motivo']);

        if ($request->routeIs('coordinacion.material.entrada')) {
            return redirect()->route('coordinacion.movimientos', ['tipo' => 'entrada'])->with('status', 'Entrada registrada.');
        }

        return back()->with('status', 'Entrada registrada.');
    }

    public function salida(Request $request, Material $material): RedirectResponse
    {
        $datos = $request->validate([
            'cantidad' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999'],
            'motivo' => ['required', 'string', 'max:250'],
            'prestado_a' => $material->esHerramienta() ? ['required', 'string', 'max:150'] : ['exclude'],
        ], [], ['prestado_a' => 'persona que recibe el préstamo']);

        try {
            $this->almacenService->registrarSalidaInventario($material, (float) $datos['cantidad'], $request->user(), $datos['motivo'], $datos['prestado_a'] ?? null);
        } catch (BusinessRuleException $exception) {
            return back()->withErrors(['cantidad' => $exception->getMessage()])->withInput();
        }

        $ruta = $request->routeIs('coordinacion.material.salida') ? 'coordinacion.movimientos' : 'almacen.movimientos';

        return redirect()->route($ruta, ['tipo' => 'salida'])->with('status', 'Salida registrada.');
    }

    public function devolverPrestamo(Request $request, MovimientoMaterial $movimiento): RedirectResponse
    {
        try {
            $this->almacenService->devolverPrestamo($movimiento, $request->user());
        } catch (BusinessRuleException $exception) {
            return back()->withErrors(['prestamo' => $exception->getMessage()]);
        }

        return redirect()->route('almacen.movimientos', ['tipo' => 'salida'])->with('status', 'Devolución registrada.');
    }

    public function marcarPrestamoNoDevuelto(MovimientoMaterial $movimiento): RedirectResponse
    {
        $actualizado = MovimientoMaterial::whereKey($movimiento->getKey())
            ->where('tipo_movimiento', 'salida')
            ->where('clase_salida', 'prestamo')
            ->whereNull('devuelto_en')
            ->whereNull('no_devuelto_en')
            ->update(['no_devuelto_en' => now()]);

        if (! $actualizado) {
            return back()->withErrors(['prestamo' => 'Solo se puede marcar un préstamo pendiente como no devuelto.']);
        }

        return redirect()->route('almacen.movimientos', ['tipo' => 'salida'])->with('status', 'Préstamo marcado como no devuelto.');
    }

    /**
     * Muestra las requisiciones de material pendientes de ventanilla y preavisos de cuadrillas.
     */
    public function requisicionesPendientes(Request $request): View|JsonResponse
    {
        $esCoordinacion = $request->routeIs('coordinacion.requisiciones');
        $orden = $request->integer('orden');
        $filtro = $request->query('vista');
        $vista = in_array($filtro, ['pendientes', 'recogidas', 'otras', 'todas'], true)
            ? $filtro : ($esCoordinacion ? 'todas' : 'pendientes');
        $estado = 'descripcion->estado_requisicion';
        $paginasRequisiciones = BitacoraSistema::requisiciones()->with('usuario')
            ->when($orden > 0, fn ($query) => $query->whereIn('descripcion->id_orden', [$orden, (string) $orden]))
            ->when($vista === 'pendientes', fn ($query) => $query->where(fn ($pendientes) => $pendientes
                ->whereNull($estado)->orWhereIn($estado, ['pendiente', 'aprobada'])))
            ->when($vista === 'recogidas', fn ($query) => $query->whereIn($estado, ['entregada', 'recogida', 'cerrada']))
            ->when($vista === 'otras', fn ($query) => $query->whereNotIn($estado, ['pendiente', 'aprobada', 'entregada', 'recogida', 'cerrada']))
            ->latest('id_bitacora')
            ->paginate(30)->withQueryString();

        $requisiciones = $paginasRequisiciones->getCollection()->map(function ($registro) {
            $detalles = json_decode((string) $registro->descripcion, true) ?? [];

            return [
                'id_requisicion' => $registro->id_bitacora,
                'fecha_solicitud' => $registro->fecha,
                'usuario_solicitante' => $detalles['tecnico'] ?? $registro->usuario?->name ?? 'Técnico Especialista',
                'id_orden' => $detalles['id_orden'] ?? null,
                'folio_orden' => $detalles['folio_orden'] ?? ('OT-2026-'.($detalles['id_orden'] ?? '0000')),
                'total_items' => $detalles['total_items'] ?? count($detalles['insumos'] ?? []),
                'insumos' => $detalles['insumos'] ?? [],
                'tipo' => $registro->accion,
                'recoleccion' => $detalles['fecha_estimada_recoleccion'] ?? null,
                'instrucciones' => $detalles['instrucciones'] ?? null,
                'motivo_cancelacion' => $detalles['motivo_cancelacion'] ?? null,
                'entrega' => $detalles['entrega'] ?? null,
                'fuera_catalogo' => $detalles['fuera_catalogo'] ?? filled($detalles['insumos'][0]['nombre_solicitado'] ?? null),
                'movimientos_salida' => $detalles['id_movimientos_salida'] ?? [],
                'fecha_entrega' => $detalles['fecha_entrega'] ?? null,
                'devolucion' => $detalles['devolucion'] ?? null,
                'cantidad_devuelta' => $detalles['cantidad_devuelta'] ?? null,
                'fecha_devolucion' => $detalles['fecha_devolucion'] ?? null,
                'estado' => $detalles['estado_requisicion'] ?? 'pendiente',
            ];
        });

        $responsables = OrdenTrabajo::with('tecnico:id,name')
            ->whereKey($requisiciones->whereIn('estado', ['pendiente', 'aprobada'])->pluck('id_orden')->filter()->unique()->all())
            ->get()->keyBy('id_orden');
        $requisiciones = $requisiciones->map(function (array $requisicion) use ($responsables): array {
            $requisicion['tecnico_responsable'] = in_array($requisicion['estado'], ['pendiente', 'aprobada'], true)
                ? $responsables->get($requisicion['id_orden'])?->tecnico?->name
                : null;

            return $requisicion;
        });

        // Órdenes de trabajo activas listas para despacho
        $ordenesListasDespacho = OrdenTrabajo::with(['solicitud.espacio.edificio', 'tecnico'])
            ->whereIn('estado', ['abierta', 'asignada', 'en_proceso', 'aprobada'])
            ->latest('id_orden')
            ->limit(20)
            ->get();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'total_pendientes' => count($requisiciones),
                'requisiciones' => $requisiciones,
                'ordenes_activas' => $ordenesListasDespacho,
            ]);
        }

        return view('almacen.requisiciones', [
            'requisiciones' => $requisiciones,
            'esCoordinacion' => $esCoordinacion,
            'orden' => $orden,
            'paginasRequisiciones' => $paginasRequisiciones,
            'vista' => $vista,
            'materialesCatalogo' => ! $esCoordinacion && $requisiciones->contains(fn ($requisicion) => $requisicion['fuera_catalogo'] && $requisicion['estado'] === 'pendiente')
                ? Material::orderBy('nombre_material')->get(['id_material', 'nombre_material', 'unidad_medida']) : collect(),
            'ordenesDespacho' => $ordenesListasDespacho,
        ]);
    }

    /**
     * Despacha materiales en ventanilla, descuenta stock de existencias y genera el vale digital con auditoría.
     *
     * @param  Request|int|string|null  $ordenId
     * @param  array<int, array{id_material: int, cantidad: float}>  $itemsDespacho
     */
    public function despacharMaterial($ordenId = null, array $itemsDespacho = []): RedirectResponse|JsonResponse
    {
        $request = null;
        if ($ordenId instanceof Request) {
            $request = $ordenId;
            $ordenId = (int) ($request->input('id_orden') ?? $request->input('orden_id'));
            $itemsDespacho = $request->input('items') ?? $request->input('materiales') ?? [];
        } else {
            $ordenId = (int) $ordenId;
        }

        /** @var OrdenTrabajo|null $orden */
        $orden = OrdenTrabajo::with(['solicitud.espacio', 'tecnico'])->find($ordenId);
        if ($orden === null) {
            $msg = 'La orden de trabajo indicada para el despacho no fue localizada.';

            return ($request && $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 404)
                : back()->with('error', $msg);
        }

        if (empty($itemsDespacho) || ! is_array($itemsDespacho)) {
            $msg = 'Debe indicar al menos un material e indicar la cantidad a entregar.';

            return ($request && $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        /** @var User $usuarioAlmacen */
        $usuarioAlmacen = Auth::user()
            ?? User::whereHas('roles', fn ($q) => $q->where('nombre_rol', 'like', '%almacen%'))->first()
            ?? User::first();

        try {
            // 1. Ejecución del despacho mediante el servicio especializado (validaciones, descuento e inserción en Kardex)
            $movimientos = $this->almacenService->despacharMateriales(
                $orden,
                $usuarioAlmacen,
                $itemsDespacho
            );

            // 2. Generación formal del Vale Digital Foliado (VAL-2026-XXXX)
            $metodo = $request ? ($request->input('metodo_validacion') ?? 'QR_DIGITAL') : 'QR_DIGITAL';
            $valeDigital = $this->generarValeDigital($orden, $movimientos, $metodo);

            // 3. INSERCIÓN OBLIGATORIA EN BITÁCORA DE AUDITORÍA
            BitacoraSistema::create([
                'id_usuario' => $usuarioAlmacen->id,
                'accion' => 'DESPACHO_VALE_DIGITAL_AUDITORIA',
                'descripcion' => json_encode([
                    'modulo' => 'ALMACEN_SUMINISTROS',
                    'evento' => 'DESPACHO_OFICIAL_VENTANILLA',
                    'folio_vale' => $valeDigital['folio_vale'],
                    'id_orden' => $orden->id_orden,
                    'tecnico_receptor_id' => $orden->id_tecnico,
                    'tecnico_receptor_nombre' => $orden->tecnico?->name ?? 'Técnico Cuadrilla',
                    'almacenista_despachador_id' => $usuarioAlmacen->id,
                    'almacenista_nombre' => $usuarioAlmacen->name,
                    'metodo_autenticacion' => $metodo,
                    'total_materiales' => count($itemsDespacho),
                    'items' => $itemsDespacho,
                    'hash_auditoria' => $valeDigital['sello_digital_seguridad'],
                    'timestamp_oficial' => now()->toIso8601String(),
                ], JSON_UNESCAPED_UNICODE),
                'fecha' => now(),
            ]);

            $mensajeExito = "Despacho autorizado exitosamente. Se emitió el Vale Digital Oficial {$valeDigital['folio_vale']}.";

            if ($request && $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $mensajeExito,
                    'vale_digital' => $valeDigital,
                    'movimientos' => $movimientos,
                ], 200);
            }

            return back()->with('status', $mensajeExito)->with('vale_generado', $valeDigital);

        } catch (ApprovalRequiredException|InsufficientStockException|BusinessRuleException $e) {
            return ($request && $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return ($request && $request->wantsJson())
                ? response()->json(['success' => false, 'message' => 'Error en despacho: '.$e->getMessage()], 500)
                : back()->with('error', 'Error en despacho: '.$e->getMessage());
        }
    }

    /**
     * Emite la constancia oficial y estructura del Vale Digital foliado con sello de integridad.
     *
     * @param  OrdenTrabajo|int|string  $orden
     * @param  array<int, mixed>  $movimientos
     * @return array<string, mixed>
     */
    public function generarValeDigital($orden, array $movimientos = [], ?string $metodoValidacion = 'QR_DIGITAL'): array
    {
        $idOrden = $orden instanceof OrdenTrabajo ? $orden->id_orden : (int) $orden;
        $ordenModel = $orden instanceof OrdenTrabajo ? $orden : OrdenTrabajo::with(['solicitud', 'tecnico'])->find($idOrden);

        $folioVale = 'VAL-'.date('Y').'-'.str_pad((string) $idOrden, 4, '0', STR_PAD_LEFT);
        $selloDigital = hash('sha256', $folioVale.'-'.$idOrden.'-'.now()->timestamp.'-'.config('app.key'));

        $detallesInsumos = [];
        foreach ($movimientos as $mov) {
            if ($mov instanceof MovimientoMaterial) {
                $detallesInsumos[] = [
                    'id_material' => $mov->id_material,
                    'material' => $mov->material?->nombre_material ?? 'Material #'.$mov->id_material,
                    'unidad_medida' => $mov->material?->unidad_medida ?? 'Pza',
                    'codigo_barras' => $mov->material?->codigo_qr_barras ?? 'N/A',
                    'cantidad_entregada' => (float) $mov->cantidad,
                    'fecha_movimiento' => $mov->fecha_movimiento?->toDateTimeString() ?? now()->toDateTimeString(),
                ];
            } elseif (is_array($mov)) {
                $detallesInsumos[] = $mov;
            }
        }

        $vale = [
            'folio_vale' => $folioVale,
            'id_orden' => $idOrden,
            'folio_solicitud' => 'FOL-'.date('Y').'-'.str_pad((string) ($ordenModel?->solicitud?->id_solicitud ?? $idOrden), 4, '0', STR_PAD_LEFT),
            'tecnico_responsable' => $ordenModel?->tecnico?->name ?? 'Técnico de Cuadrilla',
            'email_tecnico' => $ordenModel?->tecnico?->email ?? 'tecnico@tecnicos.edu.mx',
            'metodo_validacion' => $metodoValidacion ?? 'QR_DIGITAL',
            'sello_digital_seguridad' => $selloDigital,
            'fecha_emision' => now()->toDateTimeString(),
            'insumos_entregados' => $detallesInsumos,
            'estado_vale' => 'firmado_y_entregado',
        ];

        // Registro de respaldo y auditoría en bitacora_auditoria (bitacora_sistema)
        BitacoraSistema::create([
            'id_usuario' => Auth::id() ?? $ordenModel?->id_tecnico,
            'accion' => 'EMISION_VALE_DIGITAL_AUDITORIA',
            'descripcion' => json_encode([
                'folio_vale' => $folioVale,
                'id_orden' => $idOrden,
                'sello_seguridad' => $selloDigital,
                'total_insumos' => count($detallesInsumos),
                'metodo' => $metodoValidacion,
            ], JSON_UNESCAPED_UNICODE),
            'fecha' => now(),
        ]);

        return $vale;
    }
}
