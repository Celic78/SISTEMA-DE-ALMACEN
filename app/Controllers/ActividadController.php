<?php

namespace App\Controllers;

use App\Http\Controllers\Controller;
use App\Models\BitacoraSistema;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ActividadController extends Controller
{
    public function index(Request $request): View
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'perfil' => ['nullable', 'in:personal,profesor,coordinador,tecnico,almacen,alumno'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', ...($request->filled('desde') ? ['after_or_equal:desde'] : [])],
        ]);
        $buscar = trim($filtros['buscar'] ?? '');
        $perfil = $filtros['perfil'] ?? '';

        $actividad = BitacoraSistema::with('usuario.roles')
            ->when($filtros['desde'] ?? null, fn ($query, $desde) => $query->whereDate('fecha', '>=', $desde))
            ->when($filtros['hasta'] ?? null, fn ($query, $hasta) => $query->whereDate('fecha', '<=', $hasta))
            ->when($perfil !== '', fn ($query) => $query->whereHas('usuario', fn ($usuarios) => $usuarios->where('email_tipo', $perfil)))
            ->when($buscar !== '', fn ($query) => $query->where(function ($registros) use ($buscar): void {
                $registros->where('accion', 'like', "%{$buscar}%")
                    ->orWhere('descripcion', 'like', "%{$buscar}%")
                    ->orWhereHas('usuario', fn ($usuarios) => $usuarios
                        ->where('name', 'like', "%{$buscar}%")
                        ->orWhere('email', 'like', "%{$buscar}%"));
            }))
            ->latest('fecha')
            ->latest('id_bitacora')
            ->paginate(50)
            ->withQueryString();

        return view('coordinacion.actividad', compact('actividad', 'buscar', 'perfil'));
    }
}
