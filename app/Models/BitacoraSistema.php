<?php

namespace App\Models;

use App\Services\AlmacenService;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class BitacoraSistema extends Model
{
    use HasFactory;

    public const ESTADOS_REQUISICION = [
        'pendiente' => 'Pendiente de aprobación',
        'aprobada' => 'Aprobada · Pendiente de recoger',
        'entregada' => 'Material recogido',
        'recogida' => 'Material recogido',
        'no_recogida' => 'Material no recogido',
        'cerrada' => 'Cerrada',
        'cancelada' => 'Cancelada',
    ];

    public static function vencioRecoleccion(?string $fecha): bool
    {
        return filled($fecha) && now(AlmacenService::ZONA_RECOLECCION)
            ->greaterThan(Carbon::parse($fecha, AlmacenService::ZONA_RECOLECCION));
    }

    #[Scope]
    protected function requisiciones(Builder $query): void
    {
        $query->whereIn('accion', ['REQUISICION_MATERIALES_ALMACEN', 'PRENOTIFICACION_DESPACHO_ALMACEN']);
    }

    public static function estadosMaterialPorOrden(array $ordenes): Collection
    {
        $ids = [...$ordenes, ...array_map('strval', $ordenes)];

        return static::query()->where('accion', 'REQUISICION_MATERIALES_ALMACEN')->whereIn('descripcion->id_orden', $ids)
            ->pluck('descripcion')
            ->map(fn (string $registro): array => json_decode($registro, true) ?? [])
            ->groupBy('id_orden')
            ->map(fn (Collection $registros): Collection => $registros
                ->countBy(fn (array $registro): string => self::ESTADOS_REQUISICION[$registro['estado_requisicion'] ?? 'pendiente']
                    ?? $registro['estado_requisicion']));
    }

    protected $table = 'bitacora_sistema';

    protected $primaryKey = 'id_bitacora';

    protected $fillable = [
        'id_usuario',
        'accion',
        'descripcion',
        'fecha',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'fecha' => 'datetime',
        ];
    }

    /**
     * Get the user who executed the action logged, if any.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_usuario', 'id');
    }
}
