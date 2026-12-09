<?php

namespace App\Services;

use App\Models\BienEspacio;
use App\Models\Espacio;
use Illuminate\Support\Str;

class CodigoBienEspacio
{
    public const FORMATO = '/^EX?[0-9]{2,}-[ALBOCX][0-9]{2,}-[A-Z]{2,4}-[0-9]{2,}$/D';

    public function prefijo(Espacio $espacio): string
    {
        $edificio = preg_match('/^Edificio\s+([0-9]+)$/iD', trim($espacio->edificio->nombre), $numero)
            ? sprintf('E%02d', (int) $numero[1])
            : sprintf('EX%02d', $espacio->id_edificio);

        $tipo = match ($espacio->tipo_espacio) {
            'Aula' => 'A',
            'Laboratorio' => 'L',
            'Baño' => 'B',
            'Oficina' => 'O',
            'Cubículo de profesores', 'Cubículo para alumnos' => 'C',
            default => 'X',
        };
        $lugar = $tipo !== 'X' && preg_match('/\b([0-9]+)$/D', trim($espacio->nombre_espacio), $numero)
            ? sprintf('%s%02d', $tipo, (int) $numero[1])
            : sprintf('X%02d', $espacio->getKey());

        return $edificio.'-'.$lugar;
    }

    public function siguiente(Espacio $espacio, string $nombre, ?string $sufijoAnterior = null): string
    {
        $prefijo = $this->prefijo($espacio);
        $clave = match (strtok(strtolower(Str::ascii(trim($nombre))), ' -')) {
            'silla', 'sillon', 'banco' => 'SIL',
            'mesa', 'escritorio' => 'MES',
            'computadora', 'computador', 'pc', 'laptop' => 'PC',
            'pupitre' => 'PUP',
            'pizarron' => 'PIZ',
            'puerta' => 'PUE',
            'persiana' => 'PER',
            'bote' => 'BAS',
            'armario', 'gabinete' => 'ARM',
            'proyector' => 'PRO',
            'ventana' => 'VEN',
            'luminaria', 'lampara' => 'LUM',
            default => 'BIE',
        };

        if ($sufijoAnterior !== null) {
            $codigo = $prefijo.'-'.$sufijoAnterior;
            if (! BienEspacio::where('codigo_inventario', $codigo)->exists()) {
                return $codigo;
            }
        }

        $base = $prefijo.'-'.$clave.'-';
        $ultimo = BienEspacio::whereLike('codigo_inventario', $base.'%')->pluck('codigo_inventario')
            ->max(fn (string $codigo): int => (int) substr($codigo, strlen($base)));

        return $base.sprintf('%02d', $ultimo + 1);
    }
}
