<?php

namespace App\Providers;

use App\Models\BitacoraSistema;
use App\Models\OrdenTrabajo;
use App\Models\Solicitud;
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
        View::composer('inicio', function (BladeView $view): void {
            $usuario = auth()->user();
            if ($usuario?->email_tipo !== 'coordinador') {
                return;
            }

            $hoy = now('America/Mexico_City')->startOfDay();
            $zonaAplicacion = config('app.timezone');
            $reporteDelDia = route('coordinacion.reportes-incidencias', ['periodo' => 'dia', 'fecha' => $hoy->toDateString()]);
            $incidencias = Solicitud::query()
                ->where('created_at', '>=', $hoy->copy()->setTimezone($zonaAplicacion))
                ->where('created_at', '<', $hoy->copy()->addDay()->setTimezone($zonaAplicacion))
                ->latest()->latest('id_solicitud')->limit(5)
                ->get(['id_solicitud', 'descripcion_falla', 'created_at'])
                ->map(fn (Solicitud $solicitud): array => [$solicitud->descripcion_falla, $solicitud->created_at, $reporteDelDia]);

            $datos = $view->getData();
            $accesos = $datos['accesos'];
            $accesos['coordinacion.movimientos'][0] = 'Entradas / Salidas';
            $view->with([
                'actividadTitulo' => 'Incidencias del día',
                'actividad' => $incidencias,
                'actividadUrl' => $reporteDelDia,
                'accesos' => $accesos,
                'seleccion' => $usuario->accesos_inicio === null ? [
                    'coordinacion.inventario', 'coordinacion.cuadrillas', 'coordinacion.movimientos', 'reportes.create',
                ] : $datos['seleccion'],
            ]);
        });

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
