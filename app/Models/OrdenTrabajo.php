<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrdenTrabajo extends Model
{
    use HasFactory;

    protected $table = 'ordenes_trabajo';

    protected $primaryKey = 'id_orden';

    protected $fillable = [
        'id_solicitud',
        'id_tecnico',
        'id_tecnico_apoyo',
        'nombre_tecnico_apoyo',
        'monto_extra',
        'monto_estimado',
        'costo_real',
        'motivo_desactivacion',
        'justificacion_costo_real',
        'requiere_aprobacion',
        'estado',
        'fecha_inicio',
        'horas_estimadas_sla',
        'fecha_asignacion',
        'fecha_fin',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto_estimado' => 'decimal:2',
            'monto_extra' => 'decimal:2',
            'costo_real' => 'decimal:2',
            'requiere_aprobacion' => 'boolean',
            'fecha_inicio' => 'datetime',
            'fecha_asignacion' => 'datetime',
            'fecha_fin' => 'datetime',
        ];
    }

    /**
     * Get the solicitud that generated this work order.
     */
    public function solicitud(): BelongsTo
    {
        return $this->belongsTo(Solicitud::class, 'id_solicitud', 'id_solicitud');
    }

    /**
     * Get the technician assigned to this work order.
     */
    public function tecnico(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_tecnico', 'id');
    }

    #[Scope]
    protected function asignadasA(Builder $query, int $idTecnico): void
    {
        $query->where(fn (Builder $ordenes) => $ordenes->where('id_tecnico', $idTecnico)
            ->orWhere('id_tecnico_apoyo', $idTecnico));
    }

    public function nombreCompaneroTecnico(int $idTecnico): ?string
    {
        if ((int) $this->id_tecnico_apoyo === $idTecnico) {
            return $this->tecnico?->name;
        }

        return $this->tecnicoApoyo?->name ?? $this->nombre_tecnico_apoyo;
    }

    public function tecnicoApoyo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_tecnico_apoyo');
    }

    /**
     * Get the tasks checklist for this work order.
     */
    public function tareas(): HasMany
    {
        return $this->hasMany(TareaOrden::class, 'id_orden', 'id_orden');
    }

    /**
     * Get the approvals for this work order.
     */
    public function aprobaciones(): HasMany
    {
        return $this->hasMany(Aprobacion::class, 'id_orden', 'id_orden');
    }

    public function necesitaReasignacion(): bool
    {
        return $this->tecnico?->estado_registro === 'desactivado'
            && in_array($this->estado, ['requiere_aprobacion', 'asignada', 'aprobada', 'en_proceso', 'en_espera', 'en_pruebas'], true)
            && $this->solicitud?->id_solicitud_padre === null;
    }

    public function puedeCambiarTecnico(): bool
    {
        return $this->id_tecnico !== null
            && in_array($this->estado, ['requiere_aprobacion', 'asignada', 'aprobada', 'en_proceso', 'en_espera', 'en_pruebas'], true)
            && $this->solicitud?->id_solicitud_padre === null;
    }

    public function puedeDesactivarse(): bool
    {
        return $this->fecha_inicio === null
            && in_array($this->estado, ['abierta', 'asignada', 'aprobada', 'requiere_aprobacion'], true);
    }

    public function tieneAprobacion(): bool
    {
        return ! $this->requiere_aprobacion
            || $this->estado === 'aprobada'
            || $this->aprobaciones()->where('estado', 'aprobada')->exists();
    }

    /**
     * Get the material movements associated with this work order.
     */
    public function movimientosMaterial(): HasMany
    {
        return $this->hasMany(MovimientoMaterial::class, 'id_orden', 'id_orden');
    }

    /**
     * Get the status transition history for this work order.
     */
    public function historialEstados(): HasMany
    {
        return $this->hasMany(HistorialEstado::class, 'id_orden', 'id_orden');
    }

    /**
     * Get closing evidence files (before/after photos, acts) for this work order.
     */
    public function evidenciasCierre(): HasMany
    {
        return $this->hasMany(EvidenciaCierre::class, 'id_orden', 'id_orden');
    }

    /**
     * Get the final executive report for this work order.
     */
    public function reporteFinal(): HasOne
    {
        return $this->hasOne(ReporteFinal::class, 'id_orden', 'id_orden');
    }
}
