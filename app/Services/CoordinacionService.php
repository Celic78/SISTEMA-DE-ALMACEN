<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ApprovalRequiredException;
use App\Exceptions\BusinessRuleException;
use App\Models\Aprobacion;
use App\Models\BitacoraSistema;
use App\Models\HistorialEstado;
use App\Models\OrdenTrabajo;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoordinacionService
{
    /**
     * Threshold amount in MXN triggering mandatory coordinator approval.
     */
    public const LIMITE_PRESUPUESTO_APROBACION = 15000.00;

    public const ESTADOS_ORDEN_VINCULABLE = ['abierta', 'requiere_aprobacion', 'asignada', 'aprobada', 'en_proceso', 'en_espera', 'en_pruebas'];

    /**
     * High-risk operational keywords requiring special sign-off.
     *
     * @var list<string>
     */
    protected array $palabrasClaveAltoRiesgo = [
        'altura',
        'alturas',
        'andamio',
        'transformador',
        'subestacion',
        'subestación',
        'alta tension',
        'alta tensión',
        'quimico',
        'químico',
        'gas',
        'caldera',
    ];

    /**
     * Consolidate duplicate service requests under a main parent request.
     *
     * Rule: Institutional anti-duplicates allows technicians to work on one order
     * while keeping all linked requesters synchronized in chain.
     *
     * @param  list<int>  $idsSolicitudesDuplicadas
     *
     * @throws BusinessRuleException
     */
    public function consolidarReportesDuplicados(
        Solicitud $solicitudPadre,
        array $idsSolicitudesDuplicadas,
        User $coordinador
    ): int {
        if ($idsSolicitudesDuplicadas === []) {
            return 0;
        }

        return DB::transaction(function () use ($solicitudPadre, $idsSolicitudesDuplicadas, $coordinador): int {
            $hijas = Solicitud::whereIn('id_solicitud', $idsSolicitudesDuplicadas)
                ->where('id_solicitud', '!=', $solicitudPadre->id_solicitud)
                ->get();

            $afectadas = 0;
            foreach ($hijas as $hija) {
                $estadoPrevio = $hija->estado;

                $hija->update([
                    'id_solicitud_padre' => $solicitudPadre->id_solicitud,
                    'estado' => 'agrupada',
                ]);

                // Cancel initial duplicate work orders if any was opened
                if ($hija->ordenTrabajo !== null) {
                    $hija->ordenTrabajo->update(['estado' => 'cancelada_duplicada']);
                }

                $afectadas++;
            }

            BitacoraSistema::create([
                'id_usuario' => $coordinador->id,
                'accion' => 'CONSOLIDACION_DUPLICADOS',
                'descripcion' => json_encode([
                    'id_solicitud_padre' => $solicitudPadre->id_solicitud,
                    'cantidad_unificadas' => $afectadas,
                    'ids_duplicadas' => $idsSolicitudesDuplicadas,
                ], JSON_UNESCAPED_UNICODE),
                'fecha' => now(),
            ]);

            return $afectadas;
        });
    }

    public function vincularDuplicado(int $idOrdenDuplicada, int $idPrincipal, User $coordinador, string $campo): void
    {
        DB::transaction(function () use ($idOrdenDuplicada, $idPrincipal, $coordinador, $campo): void {
            $orden = OrdenTrabajo::whereKey($idOrdenDuplicada)->lockForUpdate()->first();
            $solicitudes = Solicitud::whereKey([$orden?->id_solicitud, $idPrincipal])
                ->orderBy('id_solicitud')->lockForUpdate()->get()->keyBy('id_solicitud');
            $principal = $solicitudes->get($idPrincipal);
            $duplicado = $solicitudes->get($orden?->id_solicitud);

            if (! $principal || ! $duplicado
                || ! $this->candidatosParaVincular([$duplicado->getKey()])->where('principal.id_solicitud', $principal->getKey())->exists()) {
                throw ValidationException::withMessages([
                    $campo => 'Elige un duplicado abierto y sin vínculos, de la misma ubicación y categoría que el reporte principal activo.',
                ]);
            }

            $this->consolidarReportesDuplicados($principal, [$duplicado->getKey()], $coordinador);
        }, 3);
    }

    public function desactivarReporte(OrdenTrabajo $orden, User $coordinador, string $motivo): void
    {
        DB::transaction(function () use ($orden, $coordinador, $motivo): void {
            $actual = OrdenTrabajo::whereKey($orden->getKey())->lockForUpdate()->firstOrFail();
            $solicitud = Solicitud::whereKey($actual->id_solicitud)->lockForUpdate()->firstOrFail();

            if (! $actual->puedeDesactivarse() || $solicitud->id_solicitud_padre !== null) {
                throw ValidationException::withMessages([
                    'motivo_desactivacion' => 'Solo se puede desactivar un reporte principal cuyo trabajo aún no haya iniciado.',
                ]);
            }

            $estadoAnterior = $actual->estado;
            $actual->update(['estado' => 'cancelada', 'motivo_desactivacion' => $motivo]);
            $solicitud->update(['estado' => 'cancelada']);
            $solicitud->solicitudesHijas()->update(['estado' => 'cancelada']);
            HistorialEstado::create([
                'id_orden' => $actual->getKey(),
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => 'cancelada',
                'id_usuario_cambio' => $coordinador->getKey(),
                'fecha_cambio' => now(),
            ]);
        }, 3);
    }

    public function desvincularDuplicado(OrdenTrabajo $orden, Solicitud $duplicado, User $coordinador): void
    {
        DB::transaction(function () use ($orden, $duplicado, $coordinador): void {
            $ordenDuplicada = $duplicado->ordenTrabajo()->lockForUpdate()->first();
            $reporte = Solicitud::whereKey($duplicado->getKey())->lockForUpdate()->firstOrFail();

            if ((int) $reporte->id_solicitud_padre !== (int) $orden->id_solicitud
                || $ordenDuplicada?->estado !== 'cancelada_duplicada') {
                throw ValidationException::withMessages(['duplicado' => 'El reporte ya no pertenece a este grupo o su orden cambió.']);
            }

            $reporte->update(['id_solicitud_padre' => null, 'estado' => 'pendiente']);
            $ordenDuplicada->update(['estado' => 'abierta']);

            BitacoraSistema::create([
                'id_usuario' => $coordinador->getKey(),
                'accion' => 'DESVINCULACION_DUPLICADO',
                'descripcion' => json_encode([
                    'id_solicitud_padre' => $orden->id_solicitud,
                    'id_solicitud' => $reporte->getKey(),
                ], JSON_THROW_ON_ERROR),
                'fecha' => now(),
            ]);
        });
    }

    public function candidatosParaVincular(?array $idsOrigen = null): Builder
    {
        return DB::table('solicitudes as principal')
            ->join('solicitudes as origen', function ($union): void {
                $union->on('principal.id_categoria', '=', 'origen.id_categoria')
                    ->on('principal.id_solicitud', '<>', 'origen.id_solicitud');
            })
            ->join('ordenes_trabajo as orden_origen', 'orden_origen.id_solicitud', '=', 'origen.id_solicitud')
            ->where('orden_origen.estado', 'abierta')
            ->whereNull('origen.id_solicitud_padre')
            ->whereNotExists(fn ($hijas) => $hijas->selectRaw('1')->from('solicitudes as hija')
                ->whereColumn('hija.id_solicitud_padre', 'origen.id_solicitud'))
            ->join('ordenes_trabajo as orden_principal', 'orden_principal.id_solicitud', '=', 'principal.id_solicitud')
            ->whereIn('orden_principal.estado', self::ESTADOS_ORDEN_VINCULABLE)
            ->when($idsOrigen !== null, fn ($query) => $query->whereIn('origen.id_solicitud', $idsOrigen))
            ->whereNull('principal.id_solicitud_padre')
            ->where(fn ($bien) => $bien->whereNull('principal.id_bien_espacio')
                ->orWhereNull('origen.id_bien_espacio')
                ->orWhereColumn('principal.id_bien_espacio', 'origen.id_bien_espacio'))
            ->where(function ($ubicacion): void {
                $ubicacion->whereColumn('principal.id_espacio', 'origen.id_espacio')
                    ->orWhere(function ($historica): void {
                        $historica->where(fn ($sinCatalogo) => $sinCatalogo->whereNull('principal.id_espacio')->orWhereNull('origen.id_espacio'))
                            ->whereRaw("NULLIF(LOWER(TRIM(principal.ubicacion_libre)), '') = LOWER(TRIM(origen.ubicacion_libre))");
                    });
            });
    }

    /**
     * Cascade status changes from a parent ticket to all associated duplicate requests.
     */
    public function sincronizarEstadoSolicitudesHijas(
        Solicitud $solicitudPadre,
        string $nuevoEstado,
        User $usuarioCambio,
        ?string $motivo = null
    ): int {
        $hijas = $solicitudPadre->solicitudesHijas()->get();

        foreach ($hijas as $hija) {
            $hija->update(['estado' => $nuevoEstado]);
        }

        return $hijas->count();
    }

    /**
     * Evaluate if a work order triggers high risk or budget approval thresholds.
     */
    public function evaluarRequiereAprobacion(
        float $montoEstimado,
        bool $esAltoRiesgo = false,
        ?string $descripcion = null
    ): bool {
        if ($esAltoRiesgo || $montoEstimado >= self::LIMITE_PRESUPUESTO_APROBACION) {
            return true;
        }

        if ($descripcion !== null && $descripcion !== '') {
            $normalized = mb_strtolower($descripcion);
            foreach ($this->palabrasClaveAltoRiesgo as $keyword) {
                if (str_contains($normalized, $keyword)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Formally grant coordinator authorization for a high-cost or high-risk order.
     */
    public function aprobarOrden(OrdenTrabajo $orden, User $coordinador, string $motivo): Aprobacion
    {
        return DB::transaction(function () use ($orden, $coordinador, $motivo): Aprobacion {
            $estadoAnterior = $orden->estado;

            $aprobacion = Aprobacion::create([
                'id_orden' => $orden->id_orden,
                'id_coordinador' => $coordinador->id,
                'estado' => 'aprobada',
                'motivo' => trim($motivo),
            ]);

            $orden->update([
                'estado' => $orden->id_tecnico ? 'asignada' : 'aprobada',
            ]);

            HistorialEstado::create([
                'id_orden' => $orden->id_orden,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $orden->estado,
                'id_usuario_cambio' => $coordinador->id,
                'fecha_cambio' => now(),
            ]);

            BitacoraSistema::create([
                'id_usuario' => $coordinador->id,
                'accion' => 'ORDEN_APROBADA',
                'descripcion' => json_encode([
                    'id_orden' => $orden->id_orden,
                    'motivo' => $motivo,
                    'monto_estimado' => $orden->monto_estimado,
                ], JSON_UNESCAPED_UNICODE),
                'fecha' => now(),
            ]);

            return $aprobacion;
        });
    }

    /**
     * Formally reject an approval request for a work order.
     */
    public function rechazarOrden(OrdenTrabajo $orden, User $coordinador, string $motivo): Aprobacion
    {
        return DB::transaction(function () use ($orden, $coordinador, $motivo): Aprobacion {
            $estadoAnterior = $orden->estado;

            $aprobacion = Aprobacion::create([
                'id_orden' => $orden->id_orden,
                'id_coordinador' => $coordinador->id,
                'estado' => 'rechazada',
                'motivo' => trim($motivo),
            ]);

            $orden->update(['estado' => 'rechazada']);

            HistorialEstado::create([
                'id_orden' => $orden->id_orden,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => 'rechazada',
                'id_usuario_cambio' => $coordinador->id,
                'fecha_cambio' => now(),
            ]);

            return $aprobacion;
        });
    }

    /**
     * Determine current active operational shift based on time of day.
     *
     * Matutino:   07:00 - 13:00 (7:00 AM - 1:00 PM)
     * Vespertino: 13:00 - 19:00 (1:00 PM - 7:00 PM)
     */
    public function determinarTurnoActual(?Carbon $momento = null): ?string
    {
        $hora = ($momento ?? now())->hour;

        if ($hora >= 7 && $hora < 13) {
            return 'Matutino';
        }

        if ($hora >= 13 && $hora < 19) {
            return 'Vespertino';
        }

        return null;
    }

    /**
     * Retrieve available technicians by operational shift.
     *
     * @return Collection<int, User>
     */
    public function obtenerTecnicosDisponibles(?string $turno = null): Collection
    {
        $turnoFiltro = $turno ?? $this->determinarTurnoActual();

        return User::whereHas('roles', function ($q) use ($turnoFiltro) {
            $q->where(function ($sub) {
                $sub->where('nombre_rol', 'Tecnico')
                    ->orWhere('nombre_rol', 'Técnico');
            });

            if ($turnoFiltro !== null) {
                $q->where(function ($sub) use ($turnoFiltro) {
                    $sub->where('usuario_rol.turno_tecnico', 'like', "%{$turnoFiltro}%");
                });
            }
        })->get();
    }

    /**
     * Assign a technician to a work order enforcing cost and risk validation.
     *
     * @throws ApprovalRequiredException
     * @throws BusinessRuleException
     */
    public function reasignarOrden(OrdenTrabajo $orden, int $idTecnico, User $coordinador): void
    {
        DB::transaction(function () use ($orden, $idTecnico, $coordinador): void {
            $idAnterior = (int) $orden->id_tecnico;
            $tecnicos = User::with('roles')->whereKey([$idAnterior, $idTecnico])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $actual = OrdenTrabajo::with('solicitud')->lockForUpdate()->findOrFail($orden->getKey());

            abort_unless((int) $actual->id_tecnico === $idAnterior, 409);
            $actual->setRelation('tecnico', $tecnicos->get($idAnterior));
            abort_unless($actual->puedeCambiarTecnico(), 409);

            $tecnico = $tecnicos->get($idTecnico);
            if ($idTecnico === $idAnterior || $tecnico?->estado_registro !== 'aprobado' || $tecnico->email_tipo !== 'tecnico' || ! $tecnico->hasRol('Tecnico')) {
                throw ValidationException::withMessages(['id_tecnico' => 'Selecciona un técnico con cuenta activa.']);
            }

            $actual->id_tecnico = $tecnico->getKey();
            if ((int) $actual->id_tecnico_apoyo === $idTecnico) {
                $actual->id_tecnico_apoyo = null;
            }
            $actual->save();

            BitacoraSistema::create([
                'id_usuario' => $coordinador->getKey(),
                'accion' => 'REASIGNACION_TECNICO',
                'descripcion' => json_encode([
                    'id_orden' => $actual->getKey(),
                    'id_tecnico_anterior' => $idAnterior,
                    'id_tecnico' => $tecnico->getKey(),
                    'estado_orden' => $actual->estado,
                ], JSON_THROW_ON_ERROR),
                'fecha' => now(),
            ]);
        }, 3);
    }

    public function asignarTecnicoAOrden(
        OrdenTrabajo $orden,
        User $tecnico,
        User $coordinador,
        float $montoEstimado = 0.00,
        bool $esAltoRiesgo = false,
        bool $costoExtra = false,
        float $montoExtra = 0.00,
        ?User $tecnicoApoyo = null,
        ?string $nombreTecnicoApoyo = null
    ): OrdenTrabajo {
        return DB::transaction(function () use ($orden, $tecnico, $coordinador, $montoEstimado, $esAltoRiesgo, $costoExtra, $montoExtra, $tecnicoApoyo, $nombreTecnicoApoyo): OrdenTrabajo {
            $montoEstimado = round($montoEstimado + $montoExtra, 2);
            $descripcion = $orden->solicitud?->descripcion_falla;
            $requiereAprobacion = $costoExtra || $montoExtra > 0 || $this->evaluarRequiereAprobacion($montoEstimado, $esAltoRiesgo, $descripcion);

            $estadoAnterior = $orden->estado;
            $nuevoEstado = $requiereAprobacion ? 'requiere_aprobacion' : 'asignada';

            $orden->update([
                'id_tecnico' => $tecnico->id,
                'id_tecnico_apoyo' => $tecnicoApoyo?->getKey(),
                'monto_extra' => $montoExtra,
                'nombre_tecnico_apoyo' => $nombreTecnicoApoyo,
                'fecha_asignacion' => now(),
                'monto_estimado' => $montoEstimado,
                'requiere_aprobacion' => $requiereAprobacion,
                'estado' => $nuevoEstado,
            ]);

            // Sincronizar estado en la solicitud padre
            $orden->solicitud?->update([
                'estado' => $nuevoEstado,
            ]);

            HistorialEstado::create([
                'id_orden' => $orden->id_orden,
                'estado_anterior' => $estadoAnterior,
                'estado_nuevo' => $nuevoEstado,
                'id_usuario_cambio' => $coordinador->id,
                'fecha_cambio' => now(),
            ]);

            BitacoraSistema::create([
                'id_usuario' => $coordinador->id,
                'accion' => 'ASIGNACION_TECNICO',
                'descripcion' => json_encode([
                    'id_orden' => $orden->id_orden,
                    'id_tecnico' => $tecnico->id,
                    'requiere_aprobacion' => $requiereAprobacion,
                    'monto_estimado' => $montoEstimado,
                    'monto_extra' => $montoExtra,
                    'id_tecnico_apoyo' => $tecnicoApoyo?->getKey(),
                    'nombre_tecnico_apoyo' => $nombreTecnicoApoyo,
                ], JSON_UNESCAPED_UNICODE),
                'fecha' => now(),
            ]);

            return $orden;
        });
    }
}
