<?php

namespace App\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Solicitud;
use App\Services\ExportacionCsvService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteIncidenciasController extends Controller
{
    public function __invoke(Request $request, ExportacionCsvService $csv): View|StreamedResponse
    {
        $hoy = Carbon::now('America/Mexico_City');
        $filtros = $request->validate([
            'periodo' => ['nullable', 'in:dia,semana,mes,anio'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'mes' => ['nullable', 'integer', 'between:1,12'],
            'anio' => ['nullable', 'integer', 'min:2000', 'max:9999'],
            'formato' => ['nullable', 'in:excel,pdf'],
        ]);
        $periodo = $filtros['periodo'] ?? 'mes';
        $anio = (int) ($filtros['anio'] ?? $hoy->year);
        $mes = (int) ($filtros['mes'] ?? $hoy->month);
        $fecha = Carbon::parse($filtros['fecha'] ?? $hoy->toDateString(), 'America/Mexico_City');
        $inicio = match ($periodo) {
            'semana' => $fecha->copy()->startOfWeek(Carbon::MONDAY),
            'mes' => Carbon::parse(sprintf('%04d-%02d-01', $anio, $mes), 'America/Mexico_City'),
            'anio' => Carbon::parse(sprintf('%04d-01-01', $anio), 'America/Mexico_City'),
            default => $fecha->copy()->startOfDay(),
        };
        $fin = match ($periodo) {
            'semana' => $inicio->copy()->addWeek(),
            'mes' => $inicio->copy()->addMonth(),
            'anio' => $inicio->copy()->addYear(),
            default => $inicio->copy()->addDay(),
        };
        $inicioDb = $inicio->copy()->setTimezone(config('app.timezone'));
        $finDb = $fin->copy()->setTimezone(config('app.timezone'));
        $solicitudes = Solicitud::with([
            'usuario', 'espacio.edificio', 'categoria', 'prioridad', 'ordenTrabajo.tecnico',
        ])
            ->where('created_at', '>=', $inicioDb)
            ->where('created_at', '<', $finDb)
            ->orderBy('created_at')
            ->orderBy('id_solicitud')
            ->get();

        $etiquetaPeriodo = match ($periodo) {
            'semana' => $inicio->format('d/m/Y').' al '.$fin->copy()->subDay()->format('d/m/Y'),
            'mes' => $inicio->locale('es')->isoFormat('MMMM YYYY'),
            'anio' => $inicio->format('Y'),
            default => $inicio->format('d/m/Y'),
        };
        $filas = $solicitudes->map(fn (Solicitud $solicitud): array => [
            'FOL-'.($solicitud->created_at?->format('Y') ?? $inicio->format('Y')).'-'.str_pad((string) $solicitud->id_solicitud, 4, '0', STR_PAD_LEFT),
            $solicitud->created_at?->copy()->setTimezone('America/Mexico_City')->format('d/m/Y H:i'),
            $solicitud->usuario?->name ?? 'Cuenta eliminada',
            $solicitud->usuario?->area ?: ucfirst((string) ($solicitud->usuario?->email_tipo ?? '')),
            $solicitud->espacio?->edificio?->nombre,
            $solicitud->espacio?->nombre_espacio,
            $solicitud->categoria?->nombre_categoria,
            $solicitud->prioridad?->nivel,
            $solicitud->estado,
            $solicitud->ordenTrabajo?->tecnico?->name ?? 'Sin asignar',
            $solicitud->ordenTrabajo?->estado ?? 'Sin orden asignada',
            $solicitud->descripcion_falla,
        ])->all();
        $encabezados = ['Folio', 'Fecha', 'Reportante', 'Perfil', 'Edificio', 'Espacio', 'Categoría', 'Prioridad', 'Estado del reporte', 'Técnico', 'Estado de la orden', 'Descripción'];
        $titulo = 'Reporte de incidencias · '.$etiquetaPeriodo;

        if (($filtros['formato'] ?? null) === 'excel') {
            return $csv->descargar('incidencias-'.$periodo.'-'.$inicio->format('Ymd').'.csv', $encabezados, $filas);
        }

        if (($filtros['formato'] ?? null) === 'pdf') {
            return view('reportes.exportar-print', [
                'titulo' => $titulo,
                'encabezados' => $encabezados,
                'filas' => $filas,
                'generadoPor' => $request->user()->name,
            ]);
        }

        return view('coordinacion.reportes-incidencias', [
            'solicitudes' => $solicitudes,
            'periodo' => $periodo,
            'fecha' => $fecha,
            'mes' => $mes,
            'anio' => $anio,
            'inicio' => $inicio,
            'fin' => $fin,
            'titulo' => $titulo,
            'encabezados' => $encabezados,
            'filas' => $filas,
        ]);
    }
}
