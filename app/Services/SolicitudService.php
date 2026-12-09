<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\DuplicateSolicitudException;
use App\Models\BitacoraSistema;
use App\Models\Edificio;
use App\Models\Espacio;
use App\Models\MatrizPrioridad;
use App\Models\OrdenTrabajo;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SolicitudService
{
    public const LIMITE_DIARIO_REPORTES = 3;

    public function __construct(
        protected ?EvidenciaService $evidenciaService = null
    ) {
        $this->evidenciaService ??= app(EvidenciaService::class);
    }

    /**
     * States considered active / unresolved for duplicate prevention.
     *
     * @var list<string>
     */
    protected array $estadosActivos = [
        'pendiente',
        'en_revision',
        'en_proceso',
        'abierta',
        'asignada',
        'requiere_aprobacion',
    ];

    /**
     * Retrieve all spaces strictly belonging to a specific building.
     *
     * Campus Hierarchy: Ensures spaces outside the building are never surfaced.
     *
     * @return Collection<int, Espacio>
     */
    public function obtenerEspaciosPorEdificio(int $idEdificio): Collection
    {
        return Espacio::where('id_edificio', $idEdificio)
            ->whereHas('edificio', fn ($edificio) => $edificio->whereNull('baja_en'))
            ->orderBy('tipo_espacio')
            ->orderBy('nombre_espacio')
            ->get();
    }

    /**
     * Validate that the chosen space belongs hierarchically to the given building.
     *
     * @throws BusinessRuleException
     */
    public function validarUbicacionJerarquica(int $idEdificio, int $idEspacio): bool
    {
        $pertenece = Espacio::where('id_espacio', $idEspacio)
            ->where('id_edificio', $idEdificio)
            ->whereHas('edificio', fn ($edificio) => $edificio->whereNull('baja_en'))
            ->exists();

        if (! $pertenece) {
            throw new BusinessRuleException(
                'Ubicación inválida: El espacio seleccionado no pertenece al edificio especificado.',
                422
            );
        }

        return true;
    }

    /**
     * Check if the user already submitted an identical active report.
     *
     * Rule: Checks combination of (id_usuario + id_espacio + id_categoria + optional fecha_falla) with active status.
     */
    public function existeSolicitudDuplicadaUsuario(
        int $idUsuario,
        int $idEspacio,
        int $idCategoria,
        Carbon|string|null $fechaFalla = null
    ): bool {
        $query = Solicitud::where('id_usuario', $idUsuario)
            ->where('id_espacio', $idEspacio)
            ->where('id_categoria', $idCategoria)
            ->whereIn('estado', $this->estadosActivos);

        if ($fechaFalla !== null) {
            $fecha = $fechaFalla instanceof Carbon ? $fechaFalla : Carbon::parse($fechaFalla);
            $query->whereDate('fecha_hallazgo', $fecha->toDateString());
        }

        return $query->exists();
    }

    /**
     * Create a new service ticket (Solicitud) applying all university business rules.
     *
     * @param  array{
     *     id_edificio: int,
     *     id_espacio: int,
     *     id_categoria: int,
     *     id_prioridad?: int|null,
     *     descripcion_falla: string,
     *     fecha_hallazgo?: string|Carbon|null,
     *     evidencia_url?: string|null
     * }  $datos
     *
     * @throws BusinessRuleException
     * @throws DuplicateSolicitudException
     */
    public function crearSolicitud(array $datos, User $usuario, bool $limitarReportesDiarios = false): Solicitud
    {
        $idEdificio = (int) ($datos['id_edificio'] ?? 0);
        $idEspacio = (int) ($datos['id_espacio'] ?? 0);
        $idCategoria = (int) ($datos['id_categoria'] ?? 0);

        $ubicacionLibre = $datos['ubicacion_libre'] ?? null;
        $huella = $datos['huella_reporte'] ?? null;

        if ($ubicacionLibre === null) {
            if ($idEdificio <= 0 || $idEspacio <= 0 || $idCategoria <= 0) {
                throw new BusinessRuleException('Edificio, espacio y categoría son obligatorios para reportar la falla.');
            }

            $this->validarUbicacionJerarquica($idEdificio, $idEspacio);

            if ($this->existeSolicitudDuplicadaUsuario($usuario->id, $idEspacio, $idCategoria, $datos['fecha_hallazgo'] ?? null)) {
                throw new DuplicateSolicitudException(
                    'Ya cuenta con un reporte registrado para esta misma ubicación y categoría en proceso de atención.'
                );
            }
        }

        // Resolución de prioridad por defecto si no se proporcionó
        $idPrioridad = $datos['id_prioridad'] ?? null;
        if ($idPrioridad === null) {
            $prioridadDefault = MatrizPrioridad::where('nivel', 'Media')->first()
                ?? MatrizPrioridad::first();
            $idPrioridad = $prioridadDefault?->id_prioridad;
        }

        // Procesamiento de evidencia física/digital si se adjuntó un archivo
        $evidenciaUrl = $datos['evidencia_url'] ?? null;

        return DB::transaction(function () use ($datos, $usuario, $idEspacio, $idCategoria, $idPrioridad, $evidenciaUrl, $ubicacionLibre, $huella, $limitarReportesDiarios): Solicitud {
            if ($idEspacio > 0) {
                $espacio = Espacio::whereKey($idEspacio)->lockForUpdate()->firstOrFail();
                $edificio = $espacio->edificio()->lockForUpdate()->firstOrFail();
                if ($edificio->baja_en !== null) {
                    throw new BusinessRuleException('El edificio está dado de baja. Selecciona otra ubicación.');
                }
            }

            if ($huella !== null || $limitarReportesDiarios) {
                User::whereKey($usuario->getKey())->lockForUpdate()->firstOrFail();
            }

            if ($huella !== null && $usuario->solicitudes()->where('huella_reporte', $huella)->exists()) {
                throw new DuplicateSolicitudException('Ya registraste un reporte con los mismos datos y evidencia.');
            }

            if ($limitarReportesDiarios) {
                $inicio = now('America/Mexico_City')->startOfDay();
                $zonaBase = config('app.timezone');
                $reportes = $usuario->solicitudes()
                    ->where('created_at', '>=', $inicio->copy()->setTimezone($zonaBase))
                    ->where('created_at', '<', $inicio->copy()->addDay()->setTimezone($zonaBase))
                    ->count();

                if ($reportes >= self::LIMITE_DIARIO_REPORTES) {
                    throw new BusinessRuleException('Ya registraste 3 reportes hoy. Podrás enviar otro mañana.');
                }
            }

            if (($datos['archivo_evidencia'] ?? null) instanceof UploadedFile) {
                $evidenciaUrl = $this->evidenciaService->almacenarEvidenciaSolicitud($datos['archivo_evidencia']);
            }

            $descripcion = trim((string) $datos['descripcion_falla']);
            $principal = null;
            if ($idEspacio > 0) {
                $normalizada = fn (string $texto): string => mb_strtolower(trim(preg_replace('/\s+/u', ' ', $texto) ?? $texto));
                $principal = Solicitud::where('id_espacio', $idEspacio)
                    ->where('id_categoria', $idCategoria)
                    ->where('id_bien_espacio', $datos['id_bien_espacio'] ?? null)
                    ->when(! isset($datos['id_bien_espacio']), fn ($query) => $query->where('bien_reportado', $datos['bien_reportado'] ?? null))
                    ->whereNull('id_solicitud_padre')
                    ->whereHas('ordenTrabajo', fn ($orden) => $orden->whereIn('estado', CoordinacionService::ESTADOS_ORDEN_VINCULABLE))
                    ->orderBy('id_solicitud')->lockForUpdate()->get()
                    ->first(fn (Solicitud $reporte) => $normalizada($reporte->descripcion_falla) === $normalizada($descripcion));
            }

            $solicitud = Solicitud::create([
                'id_usuario' => $usuario->id,
                'id_espacio' => $idEspacio ?: null,
                'id_bien_espacio' => $datos['id_bien_espacio'] ?? null,
                'bien_reportado' => $datos['bien_reportado'] ?? null,
                'ubicacion_libre' => $ubicacionLibre,
                'huella_reporte' => $huella,
                'id_categoria' => $idCategoria,
                'id_prioridad' => $idPrioridad,
                'descripcion_falla' => $descripcion,
                'id_solicitud_padre' => $principal?->getKey(),
                'fecha_hallazgo' => $datos['fecha_hallazgo'] ?? now(),
                'estado' => $principal ? 'agrupada' : 'pendiente',
                'evidencia_url' => $evidenciaUrl,
            ]);

            // Crear orden de trabajo inicial vinculada para control operativo
            OrdenTrabajo::create([
                'id_solicitud' => $solicitud->id_solicitud,
                'id_tecnico' => null,
                'monto_estimado' => 0.00,
                'requiere_aprobacion' => false,
                'estado' => $principal ? 'cancelada_duplicada' : 'abierta',
            ]);

            // Auditoría en bitácora de sistema
            BitacoraSistema::create([
                'id_usuario' => $usuario->id,
                'accion' => 'SOLICITUD_CREADA',
                'descripcion' => json_encode([
                    'id_solicitud' => $solicitud->id_solicitud,
                    'id_espacio' => $idEspacio,
                    'id_categoria' => $idCategoria,
                    'id_solicitud_padre' => $principal?->getKey(),
                ], JSON_UNESCAPED_UNICODE),
                'fecha' => now(),
            ]);

            return $solicitud;
        });
    }

    /**
     * List all buildings along with their child spaces for map rendering.
     *
     * @return Collection<int, Edificio>
     */
    public function obtenerEdificiosConEspacios(?int $idPlantel = null): Collection
    {
        $query = Edificio::whereNull('baja_en')->with(['espacios' => function ($q) {
            $q->orderBy('nombre_espacio');
        }]);

        if ($idPlantel !== null) {
            $query->where('id_plantel', $idPlantel);
        }

        return $query->get();
    }
}
