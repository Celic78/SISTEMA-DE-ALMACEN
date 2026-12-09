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
                        ->orWhereLike('ubicacion_interna', $patron);
                });
            })
            ->when($estado !== '', fn ($consulta) => $consulta->where('estado', $estado))
            ->orderBy('nombre')->orderBy('codigo_inventario')->orderBy('id')
            ->paginate(20)->withQueryString();
        $bien = new BienEspacio(['estado' => 'bueno']);

        return view('coordinacion.bienes.index', compact('espacio', 'bienes', 'bien', 'buscar', 'estado'));
    }

    public function store(Request $request, Espacio $espacio, CodigoBienEspacio $codigos): RedirectResponse
    {
        $this->validarPlantel($espacio);
        $datos = $this->validarBien($request);

        try {
            DB::transaction(function () use ($espacio, $datos, $codigos): void {
                $espacio->edificio()->lockForUpdate()->firstOrFail();
                $espacio->bienes()->create($datos + [
                    'codigo_inventario' => $codigos->siguiente($espacio, $datos['nombre']),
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

        return view('coordinacion.bienes.editar', compact('espacio', 'bien'));
    }

    public function update(Request $request, Espacio $espacio, BienEspacio $bien): RedirectResponse
    {
        $this->validarPlantel($espacio);
        abort_unless((int) $bien->id_espacio === (int) $espacio->getKey(), 404);
        $bien->update($this->validarBien($request));

        return redirect()->route('coordinacion.bienes.index', $espacio)->with('status', 'Ficha del bien actualizada.');
    }

    private function validarPlantel(Espacio $espacio): void
    {
        $espacio->loadMissing('edificio.plantel');
        abort_unless($espacio->edificio?->plantel?->nombre === Plantel::PRINCIPAL, 404);
    }

    private function validarBien(Request $request): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:120'],
            'tipo' => ['required', 'string', 'max:80'],
            'ubicacion_interna' => ['required', 'string', 'max:150'],
            'marca' => ['nullable', 'string', 'max:80'],
            'modelo' => ['nullable', 'string', 'max:80'],
            'numero_serie' => ['nullable', 'string', 'max:80'],
            'estado' => ['required', Rule::in(array_keys(BienEspacio::ESTADOS))],
            'observaciones' => ['nullable', 'string', 'max:1500'],
        ]);
    }
}
