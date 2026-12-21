<?php

namespace App\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Plantel;
use App\Models\Solicitud;
use App\Services\CatalogoUbicaciones;
use App\Services\ExportacionCsvService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteIncidenciasController extends Controller
{
    public function __invoke(Request $request, ExportacionCsvService $csv, CatalogoUbicaciones $catalogo): View|StreamedResponse
    {
        $hoy = Carbon::now('America/Mexico_City');
        $filtros = $request->validate([
            'periodo' => ['nullable', 'in:dia,semana,mes,anio'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'mes' => ['nullable', 'integer', 'between:1,12'],
            'anio' => ['nullable', 'integer', 'min:2000', 'max:9999'],
            'id_edificio' => ['nullable', 'integer', 'exists:edificios,id_edificio'],
            'id_espacio' => ['nullable', 'integer', 'exists:espacios,id_espacio'],
            'formato' => ['nullable', 'in:excel,pdf'],
        ]);
        $plantel = Plantel::where('nombre', Plantel::PRINCIPAL)->first();
        $edificios = $plantel?->edificios()->where(fn ($consulta) => $consulta->whereNull('baja_en')->orWhereHas('espacios.solicitudes'))->orderBy('nombre')->get() ?? new Collection;
        $espaciosCatalogo = $catalogo->espacios($edificios);
        $edificioSeleccionado = $edificios->firstWhere('id_edificio', (int) ($filtros['id_edificio'] ?? 0));
        if (isset($filtros['id_edificio']) && $edificioSeleccionado === null) {
            throw ValidationException::withMessages(['id_edificio' => 'Selecciona un edificio registrado en el plantel.']);
        }
        $espacioSeleccionado = isset($filtros['id_espacio'])
            ? $espaciosCatalogo->firstWhere('id_espacio', (int) $filtros['id_espacio'])
            : null;
        if (isset($filtros['id_espacio']) && ($espacioSeleccionado === null
            || ($edificioSeleccionado !== null && (int) $espacioSeleccionado->id_edificio !== (int) $edificioSeleccionado->getKey()))) {
            throw ValidationException::withMessages(['id_espacio' => 'Selecciona un área o espacio del edificio activo.']);
        }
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
        $consulta = Solicitud::with([
            'usuario', 'espacio.edificio', 'espacio.padre.padre.padre', 'categoria', 'prioridad', 'ordenTrabajo.tecnico', 'solicitudPadre.ordenTrabajo.tecnico',
        ])
            ->where('created_at', '>=', $inicioDb)
            ->where('created_at', '<', $finDb)
            ->orderBy('created_at')
            ->orderBy('id_solicitud');
        if ($edificioSeleccionado !== null) {
            $consulta->whereHas('espacio', fn ($espacios) => $espacios->where('id_edificio', $edificioSeleccionado->getKey()));
        }
        if ($espacioSeleccionado !== null) {
            $idsEspacio = $catalogo->idsIncluyendoDescendientes($espacioSeleccionado, $espaciosCatalogo);
            $consulta->whereIn('id_espacio', $idsEspacio);
        }
        $solicitudes = $consulta->get();

        $etiquetaPeriodo = match ($periodo) {
            'semana' => $inicio->format('d/m/Y').' al '.$fin->copy()->subDay()->format('d/m/Y'),
            'mes' => $inicio->locale('es')->isoFormat('MMMM YYYY'),
            'anio' => $inicio->format('Y'),
            default => $inicio->format('d/m/Y'),
        };
        if ($edificioSeleccionado !== null) {
            $etiquetaPeriodo .= ' · '.$edificioSeleccionado->nombre;
        }
        if ($espacioSeleccionado !== null) {
            $etiquetaPeriodo .= ' · '.$espacioSeleccionado->ruta_catalogo;
        }
        $estadoLegible = static fn (string $estado): string => match ($estado) {
            'cancelada_duplicada' => 'Cancelada por duplicidad',
            'en_proceso' => 'En proceso',
            default => ucfirst(str_replace('_', ' ', $estado)),
        };
        $filas = $solicitudes->map(fn (Solicitud $solicitud): array => [
            'FOL-'.($solicitud->created_at?->format('Y') ?? $inicio->format('Y')).'-'.str_pad((string) $solicitud->id_solicitud, 4, '0', STR_PAD_LEFT),
            $solicitud->created_at?->copy()->setTimezone('America/Mexico_City')->format('d/m/Y H:i'),
            $solicitud->usuario?->name ?? 'Cuenta eliminada',
            $solicitud->usuario?->area ?: ucfirst((string) ($solicitud->usuario?->email_tipo ?? '')),
            $solicitud->espacio?->edificio?->nombre,
            $solicitud->espacio ? $catalogo->ruta($solicitud->espacio) : ($solicitud->ubicacion_libre ?? '—'),
            $solicitud->categoria?->nombre_categoria,
            $solicitud->prioridad?->nivel,
            $estadoLegible((string) $solicitud->estado),
            $solicitud->ordenTrabajo?->tecnico?->name ?? $solicitud->solicitudPadre?->ordenTrabajo?->tecnico?->name ?? 'Sin asignar',
            $estadoLegible($solicitud->ordenTrabajo?->estado ?? 'Sin orden asignada'),
            $solicitud->solicitudPadre ? 'FOL-'.$solicitud->solicitudPadre->created_at?->format('Y').'-'.str_pad((string) $solicitud->id_solicitud_padre, 4, '0', STR_PAD_LEFT) : '—',
            $solicitud->descripcion_falla,
        ])->all();
        $encabezados = ['Folio', 'Fecha', 'Reportante', 'Perfil', 'Edificio', 'Espacio', 'Categoría', 'Prioridad', 'Estado del reporte', 'Técnico', 'Estado de la orden', 'Folio principal', 'Descripción'];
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
            'edificios' => $edificios,
            'espaciosCatalogo' => $espaciosCatalogo,
            'edificioSeleccionado' => $edificioSeleccionado,
            'espacioSeleccionado' => $espacioSeleccionado,
            'inicio' => $inicio,
            'fin' => $fin,
            'titulo' => $titulo,
            'encabezados' => $encabezados,
            'filas' => $filas,
        ]);
    }
}
