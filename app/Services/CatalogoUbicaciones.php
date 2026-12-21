<?php

namespace App\Services;

use App\Models\BienEspacio;
use App\Models\Edificio;
use App\Models\Espacio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

class CatalogoUbicaciones
{
    public const TIPOS_POR_CATEGORIA = [
        'Mobiliario' => ['Mesa', 'Silla', 'Escritorio del docente', 'Silla del docente'],
    ];

    public function esGrupoAulas(Espacio $espacio): bool
    {
        return $espacio->tipo_espacio === 'Área'
            && in_array($espacio->nombre_espacio, ['Aulas de planta baja', 'Aulas de planta alta'], true);
    }

    /** @return Builder<BienEspacio> */
    public function bienesReportables(Espacio $espacio): Builder
    {
        $ids = [$espacio->getKey()];
        if ($espacio->tipo_espacio === 'Aula' && $espacio->id_espacio_padre) {
            $padre = $espacio->padre;
            if ($padre && $this->esGrupoAulas($padre) && $padre->id_edificio === $espacio->id_edificio
                && $espacio->piso && $padre->piso === $espacio->piso) {
                $ids[] = $padre->getKey();
            }
        }

        $bienes = BienEspacio::query()->whereIn('id_espacio', $ids)->where('estado', '!=', 'baja');

        return $bienes->where('tipo', 'Mobiliario');
    }

    /**
     * @param  EloquentCollection<int, Edificio>  $edificios
     * @return EloquentCollection<int, Espacio>
     */
    public function espacios(EloquentCollection $edificios): EloquentCollection
    {
        $espacios = Espacio::query()
            ->whereIn('id_edificio', $edificios->modelKeys())
            ->withCount(['hijos', 'bienes' => fn ($bienes) => $bienes->where('tipo', 'Mobiliario')->where('estado', '!=', 'baja')])
            ->orderBy('id_edificio')->orderBy('id_espacio')
            ->get();
        $porId = $espacios->keyBy(fn (Espacio $espacio): int => (int) $espacio->getKey());
        $nombresEdificio = $edificios->mapWithKeys(fn (Edificio $edificio): array => [(int) $edificio->getKey() => $edificio->nombre]);

        foreach ($espacios as $espacio) {
            $nombres = [];
            $actual = $espacio;
            $visitados = [];
            while ($actual !== null && ! isset($visitados[$actual->getKey()])) {
                $visitados[$actual->getKey()] = true;
                if ($actual === $espacio || ! $this->esGrupoAulas($actual)) {
                    $nombres[] = $actual->nombre_espacio;
                }
                $actual = $actual->id_espacio_padre === null
                    ? null
                    : $porId->get((int) $actual->id_espacio_padre);
            }
            $ruta = implode(' · ', array_reverse($nombres));
            $espacio->setAttribute('ruta_catalogo', $ruta);
            $espacio->setAttribute('ruta_completa', ($nombresEdificio[(int) $espacio->id_edificio] ?? '').' · '.$ruta);
            $espacio->setAttribute('profundidad_catalogo', max(0, count($visitados) - 1));
            $espacio->setAttribute('seleccionable_reporte', (int) $espacio->hijos_count === 0 || ((int) $espacio->bienes_count > 0 && ! $this->esGrupoAulas($espacio)));
        }

        return $espacios;
    }

    public function ruta(Espacio $espacio): string
    {
        $nombres = [];
        $actual = $espacio;
        $visitados = [];
        while ($actual !== null && ! isset($visitados[$actual->getKey()])) {
            $visitados[$actual->getKey()] = true;
            if ($actual === $espacio || ! $this->esGrupoAulas($actual)) {
                $nombres[] = $actual->nombre_espacio;
            }
            $actual->loadMissing('padre');
            $actual = $actual->getRelation('padre');
        }

        return implode(' · ', array_reverse($nombres));
    }

    /** @param Collection<int, Espacio> $espacios */
    public function idsIncluyendoDescendientes(Espacio $seleccionado, Collection $espacios): array
    {
        $hijosPorPadre = $espacios->groupBy(fn (Espacio $espacio): string => (string) ($espacio->id_espacio_padre ?? 'raiz'));
        $pendientes = [(int) $seleccionado->getKey()];
        $ids = [];

        while ($pendientes !== []) {
            $id = array_pop($pendientes);
            if (isset($ids[$id])) {
                continue;
            }
            $ids[$id] = $id;
            foreach ($hijosPorPadre->get((string) $id, collect()) as $hijo) {
                $pendientes[] = (int) $hijo->getKey();
            }
        }

        return array_values($ids);
    }
}
