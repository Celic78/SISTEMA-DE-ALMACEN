<?php

namespace App\Providers;

use App\Models\BitacoraSistema;
use App\Models\OrdenTrabajo;
use App\Models\User;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as BladeView;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        View::composer('layouts.private', function (BladeView $view): void {
            $usuario = auth()->user();

            if ($usuario?->email_tipo === 'coordinador') {
                $view->with([
                    'solicitudesDeAccesoPendientes' => User::where('estado_registro', 'pendiente')->count(),
                    'reportesPendientesDeRevision' => OrdenTrabajo::where('estado', 'abierta')->whereHas('solicitud')->count(),
                    'ordenesPorAutorizar' => OrdenTrabajo::where('estado', 'requiere_aprobacion')->whereHas('solicitud')->count(),
                ]);
            } elseif ($usuario?->email_tipo === 'almacen') {
                $view->with('requisicionesPorAprobar', BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')
                    ->where(fn ($consulta) => $consulta->whereNull('descripcion->estado_requisicion')
                        ->orWhere('descripcion->estado_requisicion', 'pendiente'))
                    ->count());
            } elseif ($usuario?->email_tipo === 'tecnico') {
                $view->with('asignacionesPendientes', OrdenTrabajo::asignadasA($usuario->id)
                    ->whereIn('estado', ['asignada', 'aprobada'])
                    ->with(['tecnico:id,name', 'tecnicoApoyo:id,name'])
                    ->latest('id_orden')->limit(5)->get());
            }
        });
    }
}
