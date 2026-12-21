<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Espacio extends Model
{
    use HasFactory;

    protected $table = 'espacios';

    protected $primaryKey = 'id_espacio';

    /** @return array<string, int|string> */
    public function cantidadesMobiliario(): array
    {
        $datos = json_decode((string) $this->referencia_bienes, true);

        return is_array($datos['cantidades'] ?? null) ? $datos['cantidades'] : [];
    }

    protected $fillable = [
        'id_edificio',
        'id_espacio_padre',
        'nombre_espacio',
        'tipo_espacio',
        'piso',
    ];

    /**
     * Get the edificio that owns the espacio.
     */
    public function edificio(): BelongsTo
    {
        return $this->belongsTo(Edificio::class, 'id_edificio', 'id_edificio');
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'id_espacio_padre', 'id_espacio');
    }

    public function hijos(): HasMany
    {
        return $this->hasMany(self::class, 'id_espacio_padre', 'id_espacio');
    }

    /**
     * Get the users assigned to this espacio.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'id_espacio', 'id_espacio');
    }

    /**
     * Get the solicitudes for this espacio.
     */
    public function bienes(): HasMany
    {
        return $this->hasMany(BienEspacio::class, 'id_espacio');
    }

    /**
     * Get the solicitudes for the espacio.
     */
    public function solicitudes(): HasMany
    {
        return $this->hasMany(Solicitud::class, 'id_espacio', 'id_espacio');
    }
}
