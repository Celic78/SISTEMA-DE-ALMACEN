<?php

namespace App\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Http\Requests\AgendaRecoleccionRequest;
use App\Models\BitacoraSistema;
use App\Models\Existencia;
use App\Models\Material;
use App\Models\OrdenTrabajo;
use App\Models\User;
use App\Services\AlmacenService;
use App\Services\NotificacionesSirem;
use App\Services\TecnicoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RequisicionController extends Controller
{
    public function solicitar(AgendaRecoleccionRequest $request, OrdenTrabajo $orden, TecnicoService $tecnicoService, NotificacionesSirem $notificaciones): RedirectResponse
    {
        $lista = $request->validate(['insumos' => ['nullable', 'array', 'max:15'], 'insumos.*' => ['array:id_material,cantidad']]);
        $insumos = array_values(array_filter($lista['insumos'] ?? [], fn (array $insumo): bool => filled($insumo['id_material'] ?? null) || filled($insumo['cantidad'] ?? null)));
        $request->merge(['insumos' => $insumos]);
        $porLista = $insumos !== [];
        $reglas = $porLista
            ? [
                'insumos' => ['required', 'array', 'min:1', 'max:15'],
                'insumos.*' => ['required', 'array:id_material,cantidad'],
                'insumos.*.id_material' => ['required', 'integer', 'distinct', 'exists:materiales,id_material'],
                'insumos.*.cantidad' => ['required', 'integer', 'min:1', 'max:999999'],
            ]
            : [
                'id_material' => ['nullable', 'integer', 'exists:materiales,id_material'],
                'cantidad' => ['nullable', 'required_with:id_material', 'integer', 'min:1', 'max:999999'],
            ];
        $datos = $request->validate($reglas + [
            'nota' => ['nullable', 'string', 'max:500'],
            'material_especial' => ['nullable', 'required_with:cantidad_especial', 'string', 'max:255'],
            'cantidad_especial' => ['nullable', 'required_with:material_especial', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999'],
        ]);
        $recoleccion = $request->momento()->format('Y-m-d\TH:i');

        $insumos = $porLista ? $datos['insumos'] : (filled($datos['id_material'] ?? null)
            ? [['id_material' => $datos['id_material'], 'cantidad' => $datos['cantidad']]]
            : []);
        $cantidades = collect($insumos)->mapWithKeys(fn (array $insumo): array => [
            (int) $insumo['id_material'] => round((float) $insumo['cantidad'], 2),
        ]);
        $materialEspecial = trim((string) ($datos['material_especial'] ?? ''));
        $cantidadEspecial = round((float) ($datos['cantidad_especial'] ?? 0), 2);
        if ($cantidades->isEmpty() && ($materialEspecial === '' || $cantidadEspecial <= 0)) {
            throw ValidationException::withMessages(['material_especial' => 'Selecciona un material o describe un material no listado con su cantidad.']);
        }

        $esCoordinacion = $request->routeIs('coordinacion.ordenes.requisicion');

        DB::transaction(function () use ($esCoordinacion, $datos, $cantidades, $materialEspecial, $cantidadEspecial, $porLista, $orden, $request, $tecnicoService, $recoleccion): void {
            $orden = OrdenTrabajo::whereKey($orden->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($esCoordinacion || (int) $orden->id_tecnico === (int) $request->user()->getKey(), 403);
            abort_unless($orden->id_tecnico !== null
                && in_array($orden->estado, ['asignada', 'aprobada', 'en_proceso', 'en_espera'], true), $esCoordinacion ? 409 : 403);

            $porAceptar = ! $esCoordinacion && in_array($orden->estado, ['asignada', 'aprobada'], true);
            if ($porAceptar) {
                abort_unless($orden->tieneAprobacion(), 409);
                $estimacion = $request->validate(['horas_estimadas_sla' => ['required', 'integer', 'min:1', 'max:168']]);
            }

            $pendientes = BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')
                ->whereIn('descripcion->id_orden', [$orden->getKey(), (string) $orden->getKey()])
                ->cursor();

            foreach ($pendientes as $registro) {
                $detalle = json_decode($registro->descripcion, true);
                if ((int) ($detalle['id_orden'] ?? 0) !== (int) $orden->getKey()
                    || ($detalle['estado_requisicion'] ?? 'pendiente') !== 'pendiente') {
                    continue;
                }

                if (collect($detalle['insumos'] ?? [])->contains(fn (array $insumo): bool => $cantidades->has((int) ($insumo['id_material'] ?? 0)))) {
                    throw ValidationException::withMessages([
                        $porLista ? 'insumos' : 'id_material' => 'Ya existe una requisición pendiente de este material para la orden.',
                    ]);
                }
            }

            $existencias = Existencia::whereIn('id_material', $cantidades->keys())->orderBy('id_material')
                ->lockForUpdate()->get()->keyBy('id_material');
            $materiales = Material::whereKey($cantidades->keys()->all())->pluck('nombre_material', 'id_material');

            foreach ($cantidades as $materialId => $cantidad) {
                $existencia = $existencias->get($materialId);
                if ($existencia === null || round((float) $existencia->cantidad_disponible - (float) $existencia->cantidad_reservada, 2) < $cantidad) {
                    throw ValidationException::withMessages([
                        $porLista ? 'insumos' : 'cantidad' => 'Almacén no pudo reservar todos los artículos solicitados. Revisa tu solicitud o consulta con Almacén.',
                    ]);
                }
            }

            if ($porAceptar) {
                $tecnicoService->iniciarOrdenConCompromiso($orden, $request->user(), (int) $estimacion['horas_estimadas_sla']);
            }

            foreach ($cantidades as $materialId => $cantidad) {
                $existencias->get($materialId)->increment('cantidad_reservada', $cantidad);
                BitacoraSistema::create([
                    'id_usuario' => $request->user()->getKey(),
                    'accion' => 'REQUISICION_MATERIALES_ALMACEN',
                    'descripcion' => json_encode([
                        'id_orden' => $orden->getKey(),
                        'reservada' => true,
                        'fecha_estimada_recoleccion' => $recoleccion,
                        'instrucciones' => $datos['nota'] ?? null,
                        'insumos' => [[
                            'id_material' => $materialId,
                            'nombre' => $materiales->get($materialId),
                            'cantidad' => $cantidad,
                        ]],
                    ], JSON_THROW_ON_ERROR),
                    'fecha' => now(),
                ]);
            }

            if ($materialEspecial !== '' && $cantidadEspecial > 0) {
                BitacoraSistema::create([
                    'id_usuario' => $request->user()->getKey(),
                    'accion' => 'REQUISICION_MATERIALES_ALMACEN',
                    'descripcion' => json_encode([
                        'id_orden' => $orden->getKey(),
                        'reservada' => false,
                        'fuera_catalogo' => true,
                        'fecha_estimada_recoleccion' => $recoleccion,
                        'instrucciones' => $datos['nota'] ?? null,
                        'insumos' => [[
                            'id_material' => null,
                            'nombre' => $materialEspecial,
                            'cantidad' => $cantidadEspecial,
                        ]],
                    ], JSON_THROW_ON_ERROR),
                    'fecha' => now(),
                ]);
            }
        });

        $destinatarios = $notificaciones->almacen();
        if (! $esCoordinacion) {
            $destinatarios = $destinatarios->concat($notificaciones->coordinacion());
        }
        $notificaciones->enviar(
            $destinatarios,
            'Nueva solicitud de material',
            'Se solicitó material para la orden #'.$orden->getKey().'. Revisa la requisición y su fecha de recolección.',
            fn (User $destinatario): string => $destinatario->isAlmacen()
                ? route('almacen.requisiciones', ['vista' => 'pendientes'])
                : route('coordinacion.requisiciones'),
            'requisicion_material',
            $request->user()
        );

        $destino = $esCoordinacion ? back() : redirect()->route('cuadrillas.index', ['estado' => 'proceso']);

        return $destino->with('status', 'Solicitud enviada a Almacén.');
    }

    public function solicitarFueraDeCatalogo(AgendaRecoleccionRequest $request, OrdenTrabajo $orden, NotificacionesSirem $notificaciones): RedirectResponse
    {
        $datos = $request->validate([
            'nombre_material' => ['required', 'string', 'max:120'],
            'cantidad' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999999'],
            'nota' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($orden, $request, $datos): void {
            $actual = OrdenTrabajo::whereKey($orden->getKey())->lockForUpdate()->firstOrFail();
            abort_unless(in_array($actual->estado, ['asignada', 'aprobada', 'en_proceso', 'en_espera', 'en_pruebas'], true)
                && $actual->id_tecnico !== null, 409);
            abort_unless($request->routeIs('coordinacion.ordenes.solicitar-material')
                || (int) $actual->id_tecnico === (int) $request->user()->getKey(), 403);

            BitacoraSistema::create([
                'id_usuario' => $request->user()->getKey(),
                'accion' => 'REQUISICION_MATERIALES_ALMACEN',
                'descripcion' => json_encode([
                    'id_orden' => $actual->getKey(),
                    'fecha_estimada_recoleccion' => $request->momento()->toDateTimeString(),
                    'instrucciones' => $datos['nota'] ?? null,
                    'fuera_catalogo' => true,
                    'insumos' => [['nombre' => $datos['nombre_material'], 'cantidad' => (float) $datos['cantidad']]],
                ], JSON_THROW_ON_ERROR),
                'fecha' => now(),
            ]);
        }, 3);

        $destinatarios = $notificaciones->almacen();
        if (! $request->routeIs('coordinacion.ordenes.solicitar-material')) {
            $destinatarios = $destinatarios->concat($notificaciones->coordinacion());
        }
        $notificaciones->enviar(
            $destinatarios,
            'Solicitud de material no catalogado',
            'Se solicitó "'.$datos['nombre_material'].'" para la orden #'.$orden->getKey().'.',
            fn (User $destinatario): string => $destinatario->isAlmacen()
                ? route('almacen.requisiciones', ['vista' => 'pendientes'])
                : route('coordinacion.requisiciones'),
            'requisicion_fuera_catalogo',
            $request->user()
        );

        return back()->with('status', 'Solicitud enviada directamente a Almacén.');
    }

    public function aprobar(Request $request, BitacoraSistema $registro, AlmacenService $almacen, NotificacionesSirem $notificaciones): RedirectResponse
    {
        abort_if($request->user()->email_tipo === 'coordinador', 403);

        $datos = $request->validate([
            'id_material' => ['nullable', 'integer', 'exists:materiales,id_material'],
        ]);

        try {
            DB::transaction(function () use ($registro, $datos, $request, $almacen): void {
                $actual = BitacoraSistema::whereKey($registro->getKey())->lockForUpdate()->firstOrFail();
                $detalle = json_decode($actual->descripcion, true, flags: JSON_THROW_ON_ERROR);
                abort_unless($actual->accion === 'REQUISICION_MATERIALES_ALMACEN' && ($detalle['estado_requisicion'] ?? 'pendiente') === 'pendiente', 409);
                $orden = OrdenTrabajo::whereKey($detalle['id_orden'])->lockForUpdate()->firstOrFail();
                abort_unless($orden->tecnico?->estado_registro === 'aprobado'
                    && in_array($orden->estado, ['asignada', 'aprobada', 'en_proceso', 'en_espera', 'en_pruebas'], true), 409);

                if ($detalle['fuera_catalogo'] ?? filled($detalle['insumos'][0]['nombre_solicitado'] ?? null)) {
                    if (empty($datos['id_material'])) {
                        throw ValidationException::withMessages(['id_material' => 'Vincula el material del inventario antes de aprobar.']);
                    }
                    $material = Material::findOrFail($datos['id_material']);
                    $detalle['insumos'][0]['id_material'] = $material->getKey();
                    $detalle['insumos'][0]['nombre_material'] = $material->nombre_material;
                }

                if ($detalle['reservada'] ?? false) {
                    foreach ($detalle['insumos'] as $insumo) {
                        $existencia = Existencia::where('id_material', $insumo['id_material'])->lockForUpdate()->firstOrFail();
                        abort_unless((float) $existencia->cantidad_reservada >= (float) $insumo['cantidad'], 409);
                        $existencia->decrement('cantidad_reservada', $insumo['cantidad']);
                    }
                }

                $movimientos = $almacen->despacharMateriales($orden, $request->user(), $detalle['insumos']);
                $detalle['id_movimientos_salida'] = collect($movimientos)->map->getKey()->all();
                $detalle['estado_requisicion'] = 'aprobada';
                $detalle['fecha_aprobacion'] = now()->toDateTimeString();
                $detalle['id_almacenista'] = $request->user()->getKey();

                $actual->update(['descripcion' => json_encode($detalle, JSON_THROW_ON_ERROR)]);
            }, 3);
        } catch (BusinessRuleException $exception) {
            throw ValidationException::withMessages(['entrega' => $exception->getMessage()]);
        }

        $detalle = json_decode((string) $registro->fresh()->descripcion, true, flags: JSON_THROW_ON_ERROR);
        $orden = OrdenTrabajo::with(['tecnico', 'solicitud.usuario'])->find($detalle['id_orden'] ?? 0);
        $destinatarios = $notificaciones->coordinacion()->concat(collect([$orden?->tecnico, $orden?->solicitud?->usuario]));
        $notificaciones->enviar(
            $destinatarios,
            'Solicitud de material aprobada',
            'Almacén aprobó y registró la salida de materiales de la orden #'.($orden?->getKey() ?? '—').'.',
            fn (User $destinatario): string => $destinatario->isTecnico()
                ? route('cuadrillas.index')
                : ($destinatario->isCoordinador() ? route('coordinacion.requisiciones') : route('reportes.index')),
            'requisicion_aprobada',
            $request->user()
        );

        return back()->with('status', 'Requisición aprobada. Se registró la salida.');
    }

    public function registrarRecoleccion(Request $request, BitacoraSistema $registro, AlmacenService $almacen, NotificacionesSirem $notificaciones): RedirectResponse
    {
        abort_if($request->user()->email_tipo === 'coordinador', 403);

        $datos = $request->validate(['recoleccion' => ['required', 'in:recogido,no_recogido,cancelar'], 'motivo' => ['required_if:recoleccion,cancelar', 'nullable', 'string', 'max:500']]);
        $recogido = $datos['recoleccion'] === 'recogido';
        $cancelar = $datos['recoleccion'] === 'cancelar';

        DB::transaction(function () use ($registro, $request, $almacen, $recogido, $cancelar, $datos): void {
            $actual = BitacoraSistema::whereKey($registro->getKey())->lockForUpdate()->firstOrFail();
            $detalle = json_decode($actual->descripcion, true, flags: JSON_THROW_ON_ERROR);
            abort_unless($actual->accion === 'REQUISICION_MATERIALES_ALMACEN' && ($detalle['estado_requisicion'] ?? null) === 'aprobada', 409);
            $orden = OrdenTrabajo::whereKey($detalle['id_orden'])->lockForUpdate()->firstOrFail();

            if (! $recogido && ! $cancelar && ! BitacoraSistema::vencioRecoleccion($detalle['fecha_estimada_recoleccion'] ?? null)) {
                throw ValidationException::withMessages(['recoleccion' => 'La cita aún no ha vencido o no tiene fecha. Para cancelar el despacho, indica el motivo.']);
            }
            if ($recogido) {
                $detalle['estado_requisicion'] = 'entregada';
                $detalle['entrega'] = 'Material recogido';
                $detalle['fecha_entrega'] = now()->toDateTimeString();
                $detalle['id_tecnico_responsable_entrega'] = $orden->id_tecnico;
            } else {
                foreach ($detalle['insumos'] as $insumo) {
                    if (blank($insumo['id_material'] ?? null)) {
                        continue;
                    }
                    $movimiento = $almacen->registrarEntradaStock((int) $insumo['id_material'], (float) $insumo['cantidad'], $request->user(), $cancelar ? 'Reintegro por cancelación del despacho' : 'Reintegro por material no recogido');
                    $detalle['id_movimientos_reintegro'][] = $movimiento->getKey();
                    $movimiento->update(['id_orden' => $orden->getKey()]);
                }
                $detalle['estado_requisicion'] = $cancelar ? 'cancelada' : 'no_recogida';
                if ($cancelar) {
                    $detalle['motivo_cancelacion'] = trim($datos['motivo']);
                }
            }

            $detalle['id_almacenista_recoleccion'] = $request->user()->getKey();
            $detalle['fecha_resultado_recoleccion'] = now()->toDateTimeString();
            $actual->update(['descripcion' => json_encode($detalle, JSON_THROW_ON_ERROR)]);
        }, 3);

        $detalle = json_decode((string) $registro->fresh()->descripcion, true, flags: JSON_THROW_ON_ERROR);
        $orden = OrdenTrabajo::with(['tecnico', 'solicitud.usuario'])->find($detalle['id_orden'] ?? 0);
        $estado = $recogido ? 'recogido' : ($cancelar ? 'reintegrado por cancelación' : 'no recogido');
        $destinatarios = $notificaciones->coordinacion()->concat(collect([$orden?->tecnico, $orden?->solicitud?->usuario]));
        $notificaciones->enviar(
            $destinatarios,
            'Estado de recolección actualizado',
            'El material de la orden #'.($orden?->getKey() ?? '—').' fue marcado como '.$estado.'.',
            fn (User $destinatario): string => $destinatario->isTecnico()
                ? route('cuadrillas.index')
                : ($destinatario->isCoordinador() ? route('coordinacion.requisiciones') : route('reportes.index')),
            'recoleccion_material',
            $request->user()
        );

        return back()->with('status', $recogido ? 'Material marcado como recogido.' : ($cancelar ? 'Despacho cancelado. Las existencias se reintegraron.' : 'Material no recogido. Las existencias se reintegraron.'));
    }
}
