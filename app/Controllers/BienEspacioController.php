<?php

namespace App\Controllers;

use App\Http\Controllers\Controller;
use App\Models\BienEspacio;
use App\Models\Espacio;
use App\Models\Plantel;
use App\Services\CodigoBienEspacio;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BienEspacioController extends Controller
{
    public function index(Request $request, Espacio $espacio): View
    {
        $this->validarPlantel($espacio);
        $filtro = $request->query('buscar');
        $buscar = is_string($filtro) ? mb_substr(trim($filtro), 0, 100) : '';
        $estado = $request->query('estado');
        $estado = is_string($estado) && isset(BienEspacio::ESTADOS[$estado]) ? $estado : '';
        $bienes = $espacio->bienes()
            ->when($buscar !== '', function ($consulta) use ($buscar): void {
                $patron = '%'.$buscar.'%';
                $consulta->where(function ($coincidencias) use ($patron): void {
                    $coincidencias->whereLike('nombre', $patron)
                        ->orWhereLike('codigo_inventario', $patron)
                        ->orWhereLike('codigo_inventario_anterior', $patron)
                        ->orWhereLike('tipo', $patron)
                        ->orWhereLike('numero_serie', $patron)
                        ->orWhereLike('serie_fabricante', $patron)
                        ->orWhereLike('ubicacion_interna', $patron);
                });
            })
            ->when($estado !== '',
                fn ($consulta) => $consulta->where('estado', $estado),
                fn ($consulta) => $consulta->where('estado', '!=', 'baja'))
            ->orderBy('nombre')->orderBy('codigo_inventario')->orderBy('id')
            ->get();
        $bien = new BienEspacio(['estado' => 'bueno']);

        return view('coordinacion.bienes.index', compact('espacio', 'bienes', 'bien', 'buscar', 'estado'));
    }


    public function store(Request $request, Espacio $espacio, CodigoBienEspacio $codigos): RedirectResponse
    {
        $this->validarPlantel($espacio);
        $datos = $this->validarBien($request);

        try {
            DB::transaction(function () use ($espacio, $datos, $codigos): void {
                $edificio = $espacio->edificio()->lockForUpdate()->firstOrFail();
                abort_if($edificio->baja_en !== null, 404);
                $serie = $codigos->siguiente($espacio, $datos['nombre']);
                $espacio->bienes()->create($datos + [
                    'codigo_inventario' => $serie,
                    'numero_serie' => $serie,
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['nombre' => 'No se pudo asignar un código de inventario. Intenta guardar de nuevo.']);
        }

        return redirect()->route('coordinacion.bienes.index', $espacio)->with('status', 'Bien agregado al espacio.');
    }

    public function edit(Espacio $espacio, BienEspacio $bien): View
    {
        $this->validarPlantel($espacio);
        abort_unless((int) $bien->id_espacio === (int) $espacio->getKey(), 404);

        $edificios = $espacio->edificio->plantel->edificios()
            ->where(fn ($consulta) => $consulta->whereNull('baja_en')->orWhereKey($espacio->id_edificio))
            ->whereHas('espacios')
            ->with(['espacios' => fn ($espacios) => $espacios->orderBy('nombre_espacio')->orderBy('id_espacio')])
            ->orderBy('nombre')->get();

        return view('coordinacion.bienes.editar', compact('espacio', 'bien', 'edificios'));
    }

    public function update(Request $request, Espacio $espacio, BienEspacio $bien, CodigoBienEspacio $codigos): RedirectResponse
    {
        $this->validarPlantel($espacio);
        abort_unless((int) $bien->id_espacio === (int) $espacio->getKey(), 404);

        $destinoDatos = $request->validate(['id_espacio_destino' => ['sometimes', 'required', 'integer']]);
        $idDestino = (int) ($destinoDatos['id_espacio_destino'] ?? $espacio->getKey());
        $traslado = $idDestino !== (int) $espacio->getKey();

        try {
            DB::transaction(function () use ($request, $espacio, $bien, $codigos, $idDestino, $traslado): void {
                $actual = $espacio->bienes()->whereKey($bien->getKey())->lockForUpdate()->firstOrFail();
                $actual->fill($this->validarBien($request, $actual));

                if ($traslado) {
                    $destino = Espacio::whereKey($idDestino)->lockForUpdate()->first();
                    $edificio = $destino?->edificio()
                        ->where('id_plantel', $espacio->edificio->id_plantel)
                        ->whereNull('baja_en')
                        ->lockForUpdate()->first();

                    if ($edificio === null) {
                        throw ValidationException::withMessages(['id_espacio_destino' => 'Selecciona un espacio de un edificio activo del plantel.']);
                    }

                    $destino->setRelation('edificio', $edificio);
                    $serie = $codigos->siguiente($destino, $actual->nombre);
                    $actual->codigo_inventario_anterior ??= $actual->codigo_inventario;
                    $actual->codigo_inventario = $serie;
                    $actual->numero_serie = $serie;
                    $actual->espacio()->associate($destino);
                }

                $actual->save();
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['id_espacio_destino' => 'No se pudo asignar una serie en el destino. Intenta guardar de nuevo.']);
        }

        return redirect()->route('coordinacion.bienes.index', $idDestino)
            ->with('status', $traslado ? 'Artículo trasladado al nuevo espacio.' : 'Ficha del bien actualizada.');
    }


    public function destroy(Request $request, Espacio $espacio, BienEspacio $bien): RedirectResponse
    {
        $this->validarPlantel($espacio);
        abort_unless((int) $bien->id_espacio === (int) $espacio->getKey(), 404);
        $request->validate(['confirmar_baja' => ['accepted']], ['confirmar_baja.accepted' => 'Marca la casilla para confirmar la baja.']);
        $bien->update(['estado' => 'baja']);

        return redirect()->route('coordinacion.bienes.index', $espacio)->with('status', 'Artículo dado de baja del inventario.');
    }


    private function validarPlantel(Espacio $espacio): void
    {
        $espacio->loadMissing('edificio.plantel');
        abort_unless($espacio->edificio?->plantel?->nombre === Plantel::PRINCIPAL, 404);
    }

    private function validarBien(Request $request, ?BienEspacio $bien = null): array
    {
        $estados = $bien?->estado === 'baja' ? BienEspacio::ESTADOS : array_diff_key(BienEspacio::ESTADOS, ['baja' => true]);

        return $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'string', 'max:80'],
            'ubicacion_interna' => ['required', 'string', 'max:150'],
            'marca' => ['nullable', 'string', 'max:80'],
            'modelo' => ['nullable', 'string', 'max:80'],
            'serie_fabricante' => ['nullable', 'string', 'max:80'],
            'estado' => ['required', Rule::in(array_keys($estados))],
            'observaciones' => ['nullable', 'string', 'max:1500'],
        ]);
    }
}
