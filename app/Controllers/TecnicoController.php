<?php

namespace App\Controllers;

use App\Exceptions\ApprovalRequiredException;
use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\BitacoraSistema;
use App\Models\HistorialEstado;
use App\Models\Material;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Services\CoordinacionService;
use App\Services\NotificacionesSirem;
use App\Services\TecnicoService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class TecnicoController extends Controller
{
    public function __construct(
        protected ?TecnicoService $tecnicoService = null,
        protected ?CoordinacionService $coordinacionService = null
    ) {
        $this->tecnicoService ??= app(TecnicoService::class);
        $this->coordinacionService ??= app(CoordinacionService::class);
    }

    /**
     * Lista las órdenes de trabajo asignadas a la cuadrilla técnica activa.
     */
    public function misOrdenes(Request $request): View|JsonResponse
    {
        /** @var User $tecnico */
        $tecnico = $request->user();
        $estados = match ($request->query('estado')) {
            'terminadas' => ['resuelta', 'concluida', 'cerrada'],
            'proceso' => ['en_proceso', 'en_espera', 'en_pruebas'],
            default => ['asignada', 'aprobada', 'requiere_aprobacion'],
        };

        $asignaciones = OrdenTrabajo::asignadasA($tecnico->id);
        $ordenes = (clone $asignaciones)->with([
            'tecnico:id,name',
            'tecnicoApoyo:id,name',
            'solicitud.espacio.edificio',
            'solicitud.categoria',
            'solicitud.prioridad',
            'tareas',
            'aprobaciones',
            'movimientosMaterial.material',
            'evidenciasCierre',
        ])
            ->whereIn('estado', $estados)
            ->latest('id_orden')
            ->paginate(15)->withQueryString();

        $conteoEstados = [
            'total' => $ordenes->total(),
            'en_proceso' => (clone $asignaciones)->where('estado', 'en_proceso')->count(),
            'asignadas' => (clone $asignaciones)->where('estado', 'asignada')->count(),
            'resueltas' => (clone $asignaciones)->whereIn('estado', ['resuelta', 'concluida'])->count(),
        ];

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'tecnico' => $tecnico->name,
                'metricas' => $conteoEstados,
                'ordenes' => $ordenes,
            ]);
        }

        return view('tecnico.mis-ordenes', [
            'ordenes' => $ordenes,
            'metricasTecnico' => $conteoEstados,
            'materiales' => Material::catalogoParaRequisiciones(),
            'estadosMaterial' => BitacoraSistema::estadosMaterialPorOrden($ordenes->modelKeys()),
        ]);
    }

    /**
     * Actualiza el estado dentro del flujo de atención de la orden de trabajo.
     */
    public function actualizarEstado(Request $request, NotificacionesSirem $notificaciones): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'id_orden' => ['required', 'integer', 'exists:ordenes_trabajo,id_orden'],
            'estado' => ['required', 'string', 'in:en_proceso,en_espera,en_pruebas,resuelta'],
            'comentarios' => ['nullable', 'string', 'max:1000'],
            'resumen_ejecutivo' => ['nullable', 'string', 'max:2000'],
            'evidencias' => ['required_if:estado,resuelta', 'array', 'max:5'],
            'evidencias.*' => ['file', 'mimes:jpeg,jpg,png,webp,mp4,webm', 'max:20480'],
        ]);

        /** @var OrdenTrabajo $orden */
        $orden = OrdenTrabajo::with('solicitud.usuario')->findOrFail($validated['id_orden']);
        /** @var User $tecnico */
        $tecnico = Auth::user();
        abort_unless($tecnico !== null && (int) $orden->id_tecnico === (int) $tecnico->id, 403);

        abort_unless(in_array($orden->estado, ['en_proceso', 'en_espera', 'en_pruebas'], true), 409);

        $estadoAnterior = $orden->estado;
        $nuevoEstado = $validated['estado'];

        try {
            if ($nuevoEstado === 'resuelta') {
                $evidencias = $validated['evidencias'];

                $this->tecnicoService->cerrarOrdenFormal(
                    $orden,
                    $tecnico,
                    now(),
                    $evidencias,
                    $validated['resumen_ejecutivo'] ?? $validated['comentarios'] ?? null
                );
            } else {
                $orden->update([
                    'estado' => $nuevoEstado,
                ]);

                $orden->solicitud?->update([
                    'estado' => $nuevoEstado,
                ]);

                if ($orden->solicitud !== null) {
                    $this->coordinacionService->sincronizarEstadoSolicitudesHijas(
                        $orden->solicitud,
                        $nuevoEstado,
                        $tecnico,
                        $validated['comentarios'] ?? "Transición técnica a {$nuevoEstado}"
                    );
                }

                HistorialEstado::create([
                    'id_orden' => $orden->id_orden,
                    'estado_anterior' => $estadoAnterior,
                    'estado_nuevo' => $nuevoEstado,
                    'id_usuario_cambio' => $tecnico->id,
                    'fecha_cambio' => now(),
                ]);

                BitacoraSistema::create([
                    'id_usuario' => $tecnico->id,
                    'accion' => 'CAMBIO_ESTADO_ORDEN',
                    'descripcion' => json_encode([
                        'id_orden' => $orden->id_orden,
                        'estado_anterior' => $estadoAnterior,
                        'estado_nuevo' => $nuevoEstado,
                        'comentarios' => $validated['comentarios'] ?? null,
                    ], JSON_UNESCAPED_UNICODE),
                    'fecha' => now(),
                ]);
            }

            $notificaciones->enviar(
                $notificaciones->coordinacion()->concat(collect([$orden->solicitud?->usuario])),
                'Reporte actualizado',
                'La orden #'.$orden->getKey().' cambió a "'.$nuevoEstado.'".'.(filled($validated['comentarios'] ?? null) ? ' Nota: '.mb_strimwidth($validated['comentarios'], 0, 160, '…') : ''),
                fn (User $destinatario): string => $destinatario->isCoordinador()
                    ? route('coordinacion.index', ['estado' => $nuevoEstado === 'resuelta' ? 'terminadas' : 'proceso'])
                    : route('reportes.index'),
                'cambio_estado_reporte',
                $tecnico
            );

            $mensaje = "Estado de la orden #{$orden->id_orden} actualizado con éxito a '{$nuevoEstado}'.";

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $mensaje,
                    'orden' => $orden->fresh(['solicitud', 'historialEstados']),
                ]);
            }

            return redirect()->route('cuadrillas.index', [
                'estado' => $nuevoEstado === 'resuelta' ? 'terminadas' : 'proceso',
            ])->with('status', $mensaje);

        } catch (BusinessRuleException|ApprovalRequiredException $e) {
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }
    }

    /**
     * Registra la estimación y compromiso de tiempo SLA para la resolución de la orden.
     */
    public function estimarTiempo(Request $request, NotificacionesSirem $notificaciones): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'id_orden' => ['required', 'integer', 'exists:ordenes_trabajo,id_orden'],
            'horas_estimadas_sla' => ['required', 'integer', 'min:1', 'max:168'],
            'fecha_inicio' => ['nullable', 'date'],
            'comentarios' => ['nullable', 'string', 'max:1000'],
        ], [
            'horas_estimadas_sla.required' => 'Debe ingresar el compromiso de horas de atención técnica SLA.',
            'horas_estimadas_sla.min' => 'El tiempo SLA mínimo es de 1 hora.',
        ]);

        /** @var OrdenTrabajo $orden */
        $orden = OrdenTrabajo::with('solicitud')->findOrFail($validated['id_orden']);
        /** @var User $tecnico */
        $tecnico = Auth::user();
        abort_unless($tecnico !== null && (int) $orden->id_tecnico === (int) $tecnico->id, 403);
        abort_unless(in_array($orden->estado, ['asignada', 'aprobada'], true), 409);

        $inicio = ! empty($validated['fecha_inicio']) ? Carbon::parse($validated['fecha_inicio']) : now();

        try {
            $ordenActualizada = DB::transaction(function () use ($orden, $tecnico, $validated, $inicio): OrdenTrabajo {
                $orden = OrdenTrabajo::whereKey($orden->getKey())->lockForUpdate()->firstOrFail();
                abort_unless((int) $orden->id_tecnico === (int) $tecnico->id, 403);
                abort_unless(in_array($orden->estado, ['asignada', 'aprobada'], true), 409);

                return $this->tecnicoService->iniciarOrdenConCompromiso(
                    $orden,
                    $tecnico,
                    (int) $validated['horas_estimadas_sla'],
                    $inicio,
                    $validated['comentarios'] ?? null
                );
            });

            $notificaciones->enviar(
                $notificaciones->coordinacion()->concat(collect([$orden->solicitud?->usuario])),
                'Trabajo iniciado',
                'El técnico inició la orden #'.$orden->getKey().' y registró un compromiso de '.$validated['horas_estimadas_sla'].' horas.',
                fn (User $destinatario): string => $destinatario->isCoordinador()
                    ? route('coordinacion.index', ['estado' => 'proceso'])
                    : route('reportes.index'),
                'orden_iniciada',
                $tecnico
            );

            $mensaje = "Compromiso SLA registrado: {$validated['horas_estimadas_sla']} hrs estimadas para la orden #{$orden->id_orden}. Labores iniciadas.";

            if ($request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => $mensaje,
                    'orden' => $ordenActualizada,
                    'horas_estimadas_sla' => $validated['horas_estimadas_sla'],
                    'fecha_compromiso_resolucion' => $inicio->copy()->addHours((int) $validated['horas_estimadas_sla'])->toDateTimeString(),
                ]);
            }

            return redirect()->route('cuadrillas.index', ['estado' => 'proceso'])->with('status', $mensaje);

        } catch (ApprovalRequiredException|BusinessRuleException $e) {
            return $request->wantsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }
    }

    /**
     * Registra una requisición de insumos o materiales para una orden de trabajo hacia Almacén.
     *
     * @param  Request|int|string  $ordenId
     * @param  array<int, array<string, mixed>>  $insumos
     */
    public function solicitarMaterial($ordenId, $insumos = []): RedirectResponse|JsonResponse
    {
        $request = null;
        if ($ordenId instanceof Request) {
            $request = $ordenId;
            $ordenId = (int) ($request->input('id_orden') ?? $request->input('orden_id'));
            $insumos = $request->input('insumos') ?? $request->input('materiales') ?? [];
        } else {
            $ordenId = (int) $ordenId;
        }

        /** @var OrdenTrabajo|null $orden */
        $orden = OrdenTrabajo::with(['solicitud', 'tecnico'])->find($ordenId);
        if ($orden === null) {
            $msg = 'La orden de trabajo indicada para la requisición no existe.';

            return ($request && $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 404)
                : back()->with('error', $msg);
        }

        if (empty($insumos) || ! is_array($insumos)) {
            $msg = 'Debe indicar al menos un material o insumo para la requisición.';

            return ($request && $request->wantsJson())
                ? response()->json(['success' => false, 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        /** @var User $tecnico */
        $tecnico = Auth::user();
        abort_unless($tecnico !== null && (int) $orden->id_tecnico === (int) $tecnico->id, 403);
        abort_unless(in_array($orden->estado, ['asignada', 'aprobada'], true), 409);

        // Estructuración y validación del detalle de insumos solicitados
        $itemsProcesados = [];
        foreach ($insumos as $item) {
            $idMaterial = (int) ($item['id_material'] ?? 0);
            $nombreMaterial = trim($item['nombre_material'] ?? $item['nombre'] ?? '');
            $cantidad = (float) ($item['cantidad'] ?? 1.0);

            if ($idMaterial > 0) {
                $material = Material::with('existencia')->find($idMaterial);
                if ($material !== null) {
                    $nombreMaterial = $material->nombre_material;
                }
            }

            $itemsProcesados[] = [
                'id_material' => $idMaterial > 0 ? $idMaterial : null,
                'nombre_material' => $nombreMaterial !== '' ? $nombreMaterial : 'Material técnico sin catalogar',
                'cantidad' => $cantidad,
                'unidad_medida' => $item['unidad_medida'] ?? 'Pieza',
                'notas' => $item['notas'] ?? null,
            ];
        }

        // Registro de auditoría y requisición oficial en Bitacora del Sistema
        $bitacora = BitacoraSistema::create([
            'id_usuario' => $tecnico->id,
            'accion' => 'REQUISICION_MATERIALES_ALMACEN',
            'descripcion' => json_encode([
                'id_orden' => $orden->id_orden,
                'folio_orden' => 'FOL-'.date('Y').'-'.str_pad((string) ($orden->solicitud?->id_solicitud ?? $orden->id_orden), 4, '0', STR_PAD_LEFT),
                'id_tecnico' => $tecnico->id,
                'tecnico_nombre' => $tecnico->name,
                'total_items' => count($itemsProcesados),
                'insumos' => $itemsProcesados,
                'estado_requisicion' => 'pendiente_despacho',
            ], JSON_UNESCAPED_UNICODE),
            'fecha' => now(),
        ]);

        $mensajeExito = 'Requisición de '.count($itemsProcesados)." insumos enviada a Almacén para la orden #{$orden->id_orden}. Lista para validación en ventanilla.";

        if ($request && $request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $mensajeExito,
                'id_orden' => $orden->id_orden,
                'requisicion_id' => $bitacora->id_bitacora,
                'items' => $itemsProcesados,
            ], 201);
        }

        return back()->with('status', $mensajeExito);
    }
}
