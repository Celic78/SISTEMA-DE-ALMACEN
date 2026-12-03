<?php

namespace App\Http\Controllers;

use App\Models\BitacoraSistema;
use App\Models\EvidenciaCierre;
use App\Models\OrdenTrabajo;
use App\Models\Solicitud;
use App\Services\EvidenciaService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class EvidenciaController extends Controller
{
    public function solicitud(Request $request, Solicitud $solicitud, EvidenciaService $evidencias): BinaryFileResponse
    {
        $orden = $solicitud->ordenTrabajo ?? $solicitud->solicitudPadre?->ordenTrabajo;
        $this->autorizar($request, $solicitud, $orden);

        return $evidencias->mostrar($solicitud->evidencia_url);
    }

    public function cierre(Request $request, EvidenciaCierre $evidencia, EvidenciaService $evidencias): BinaryFileResponse
    {
        $orden = $evidencia->ordenTrabajo;
        $this->autorizar($request, $orden->solicitud, $orden);

        return $evidencias->mostrar($evidencia->url_archivo);
    }

    public function avance(Request $request, BitacoraSistema $registro, EvidenciaService $evidencias): BinaryFileResponse
    {
        abort_unless($registro->accion === 'AVANCE_ORDEN', 404);
        $datos = json_decode($registro->descripcion, true);
        $orden = OrdenTrabajo::findOrFail($datos['id_orden'] ?? null);
        $this->autorizar($request, $orden->solicitud, $orden);

        return $evidencias->mostrar($datos['evidencia_url'] ?? null);
    }

    private function autorizar(Request $request, Solicitud $solicitud, ?OrdenTrabajo $orden): void
    {
        $usuario = $request->user();

        abort_unless(
            $usuario->isCoordinador()
            || $usuario->id === (int) $solicitud->id_usuario
            || $usuario->id === (int) $orden?->id_tecnico
            || $usuario->id === (int) $orden?->id_tecnico_apoyo,
            404
        );
    }
}
