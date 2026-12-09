<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

final class BusquedaAproximada
{
    public static function aplicar(Builder $consulta, string $texto, array $campos): void
    {
        $terminos = self::palabras($texto);
        if ($terminos === []) {
            return;
        }

        $modelo = $consulta->getModel();
        $clave = $modelo->getKeyName();
        $candidatos = (clone $consulta)->toBase()->reorder()
            ->select(array_unique([$clave, ...$campos]))
            ->lazyById(500, $clave);
        $ids = [];
        foreach ($candidatos as $candidato) {
            $palabras = self::palabras(implode(' ', array_intersect_key((array) $candidato, array_flip($campos))));
            if (array_all($terminos, fn (string $termino): bool => array_any(
                $palabras,
                fn (string $palabra): bool => self::coincide($termino, $palabra),
            ))) {
                $ids[] = $candidato->$clave;
            }
        }

        $consulta->whereIntegerInRaw($modelo->getQualifiedKeyName(), $ids);
    }

    private static function palabras(string $texto): array
    {
        return preg_split('/[^a-z0-9]+/', strtolower(Str::ascii($texto, 'es')), -1, PREG_SPLIT_NO_EMPTY);
    }

    private static function coincide(string $termino, string $palabra): bool
    {
        if (str_contains($palabra, $termino)) {
            return true;
        }

        return strlen($termino) >= 4 && ctype_alpha($termino) && ctype_alpha($palabra)
            && abs(strlen($termino) - strlen($palabra)) <= 1
            && levenshtein($termino, $palabra) === 1;
    }
}
