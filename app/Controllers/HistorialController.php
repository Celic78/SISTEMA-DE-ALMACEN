<?php

namespace App\Controllers;

use App\Http\Controllers\Controller;
use App\Models\OrdenTrabajo;
use App\Services\ExportacionCsvService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class HistorialController extends Controller
{
    public function __invoke(Request $request, ExportacionCsvService $csv): View|StreamedResponse
    {
        $filtros = $request->validate([
            'folio' => ['nullable', 'integer', 'min:1'],
            'mes' => ['nullable', 'date_format:Y-m'],
            'formato' => ['nullable', 'in:excel,pdf'],
        ]);

        $consulta = OrdenTrabajo::with([
            'solicitud.usuario',
            'solicitud.espacio.edificio',
            'tecnico',
            'evidenciasCierre',
            'reporteFinal',
        ])
            ->where(fn ($estados) => $estados
                ->whereIn('estado', ['resuelta', 'cerrada', 'concluida'])
                ->orWhere(fn ($desactivadas) => $desactivadas
                    ->where('estado', 'cancelada')
                    ->whereNotNull('motivo_desactivacion')))
            ->when($filtros['folio'] ?? null, fn ($ordenes, $folio) => $ordenes->where('id_solicitud', $folio))
            ->when($filtros['mes'] ?? null, function ($ordenes, string $mes): void {
                $inicio = Carbon::parse($mes.'-01', 'America/Mexico_City');
                $ordenes->whereHas('solicitud', fn ($solicitudes) => $solicitudes
                    ->where('created_at', '>=', $inicio->copy()->setTimezone(config('app.timezone')))
                    ->where('created_at', '<', $inicio->copy()->addMonth()->setTimezone(config('app.timezone'))));
            })
            ->latest('id_orden');

        if (isset($filtros['formato'])) {
            $filas = (clone $consulta)->get()
                ->map(fn (OrdenTrabajo $orden): array => $this->filaExportacion($orden))
                ->all();
            $encabezados = [
                'Folio del reporte',
                'Orden',
                'Fecha del reporte',
                'Fecha de cierre',
                'Edificio',
                'Espacio o ubicación',
                'Reportante',
                'Técnico responsable',
                'Estado',
                'Motivo de baja',
                'Resumen o descripción',
            ];
            $titulo = $this->titulo($filtros);

            if ($filtros['formato'] === 'excel') {
                $periodo = $filtros['mes'] ?? now('America/Mexico_City')->format('Y-m');

                return $csv->descargar('historial-reportes-'.$periodo.'.csv', $encabezados, $filas);
            }

            return view('reportes.exportar-print', [
                'titulo' => $titulo,
                'encabezados' => $encabezados,
                'filas' => $filas,
                'generadoPor' => $request->user()->name,
            ]);
        }

        $ordenes = $consulta->paginate(15)->withQueryString();

        return view('coordinacion.historial', compact('ordenes'));
    }

    /** @return list<string> */
    private function filaExportacion(OrdenTrabajo $orden): array
    {
        $solicitud = $orden->solicitud;
        $fechaReporte = $solicitud?->created_at?->copy()->setTimezone('America/Mexico_City')->format('d/m/Y H:i') ?? '—';
        $fechaCierre = $orden->fecha_fin?->copy()->setTimezone('America/Mexico_City')->format('d/m/Y H:i') ?? '—';
        $ubicacion = $solicitud?->ubicacion_libre ?: $solicitud?->espacio?->nombre_espacio;

        return [
            'FOL-'.($solicitud?->created_at?->format('Y') ?? now('America/Mexico_City')->format('Y')).'-'.str_pad((string) ($solicitud?->getKey() ?? 0), 4, '0', STR_PAD_LEFT),
            'OT-'.$orden->getKey(),
            $fechaReporte,
            $fechaCierre,
            $solicitud?->espacio?->edificio?->nombre ?? '—',
            $ubicacion ?? '—',
            $solicitud?->usuario?->name ?? 'Cuenta eliminada',
            $orden->tecnico?->name ?? 'Sin asignar',
            $orden->estado,
            $orden->motivo_desactivacion ?? '—',
            $orden->reporteFinal?->resumen_ejecutivo ?? $solicitud?->descripcion_falla ?? '—',
        ];
    }

    /** @param array{folio?: int, mes?: string} $filtros */
    private function titulo(array $filtros): string
    {
        $titulo = 'Historial de reportes';

        if (! empty($filtros['mes'])) {
            $titulo .= ' · '.Carbon::parse($filtros['mes'].'-01', 'America/Mexico_City')->locale('es')->isoFormat('MMMM YYYY');
        }

        if (! empty($filtros['folio'])) {
            $titulo .= ' · Folio #'.$filtros['folio'];
        }

        return $titulo;
    }
}
