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
        View::composer('inicio', function (BladeView $view): void {
            $usuario = auth()->user();
            $notificaciones = [];

            if ($usuario?->email_tipo === 'coordinador') {
                $solicitudes = User::where('estado_registro', 'pendiente')->count();
                $reportes = OrdenTrabajo::where('estado', 'abierta')->whereHas('solicitud')->count();
                $ordenes = OrdenTrabajo::where('estado', 'requiere_aprobacion')->whereHas('solicitud')->count();

                if ($solicitudes > 0) {
                    $notificaciones[] = [
                        'cantidad' => $solicitudes,
                        'texto' => $solicitudes === 1 ? 'Solicitud de acceso pendiente' : 'Solicitudes de acceso pendientes',
                        'url' => route('coordinacion.registros'),
                    ];
                }

                if ($reportes > 0) {
                    $notificaciones[] = [
                        'cantidad' => $reportes,
                        'texto' => $reportes === 1 ? 'Reporte por revisar' : 'Reportes por revisar',
                        'url' => route('coordinacion.index', ['estado' => 'nuevas']),
                    ];
                }

                if ($ordenes > 0) {
                    $notificaciones[] = [
                        'cantidad' => $ordenes,
                        'texto' => $ordenes === 1 ? 'Orden por autorizar' : 'Órdenes por autorizar',
                        'url' => route('coordinacion.index', ['estado' => 'autorizaciones']),
                    ];
                }
            } elseif ($usuario?->email_tipo === 'almacen') {
                $requisiciones = BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')
                    ->where(fn ($consulta) => $consulta->whereNull('descripcion->estado_requisicion')
                        ->orWhere('descripcion->estado_requisicion', 'pendiente'))
                    ->count();

                if ($requisiciones > 0) {
                    $notificaciones[] = [
                        'cantidad' => $requisiciones,
                        'texto' => $requisiciones === 1 ? 'Requisición por aprobar' : 'Requisiciones por aprobar',
                        'url' => route('almacen.requisiciones'),
                    ];
                }
            } elseif ($usuario?->email_tipo === 'tecnico') {
                $asignaciones = OrdenTrabajo::asignadasA($usuario->id)
                    ->whereIn('estado', ['asignada', 'aprobada'])
                    ->with(['tecnico:id,name', 'tecnicoApoyo:id,name'])
                    ->latest('id_orden')->limit(5)->get();

                foreach ($asignaciones as $asignacion) {
                    $companero = $asignacion->nombreCompaneroTecnico((int) $usuario->id);
                    $notificaciones[] = [
                        'cantidad' => 1,
                        'texto' => 'Orden #'.$asignacion->getKey().' asignada'.($companero ? ' · Trabajarás con '.$companero : ''),
                        'url' => route('cuadrillas.index').'#orden-'.$asignacion->getKey(),
                    ];
                }
            }

            if ($usuario !== null && method_exists($usuario, 'notifications')) {
                $avisosGuardados = $usuario->unreadNotifications()->latest()->limit(8)->get();
                foreach ($avisosGuardados as $aviso) {
                    $notificaciones[] = [
                        'cantidad' => 1,
                        'texto' => ($aviso->data['titulo'] ?? 'Notificación').': '.($aviso->data['mensaje'] ?? ''),
                        'url' => route('notificaciones.abrir', $aviso->getKey()),
                    ];
                }
            }

            $view->with('notificaciones', $notificaciones);
        });
    }
}
