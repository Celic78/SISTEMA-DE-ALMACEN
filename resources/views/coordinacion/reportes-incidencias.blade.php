@extends('layouts.private')

@section('title', 'Reportes de incidencias')

@section('content')
    <header class="module-heading">
        <span class="module-heading-icon">
            @include('partials.inicio-icono', ['icono' => 'estadisticas'])
        </span>
        <div class="module-heading-copy">
            <h1>Reportes de incidencias</h1>
            <p>Consulta las incidencias registradas por día, semana, mes o año.</p>
        </div>
        @include('partials.ilustracion-modulo', ['figura' => 'estadisticas', 'detalle' => 'requisiciones'])
    </header>
    @include('partials.alerts')
    <section class="module-panel mb-5" aria-labelledby="incidencias-filtros">
        <h2 id="incidencias-filtros" class="module-panel-title">
            @include('partials.inicio-icono', ['icono' => 'ajustes', 'clase' => 'size-5'])
            <strong>Filtros de reporte</strong>
        </h2>
        <form id="filtro-incidencias-periodo" method="GET" action="{{ route('coordinacion.reportes-incidencias') }}" class="mb-4 flex flex-wrap items-end gap-3">
            <label>Periodo
                <select name="periodo" class="block rounded border p-2">
                    @foreach (['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes', 'anio' => 'Año'] as $valor => $etiqueta)
                        <option value="{{ $valor }}" @selected($periodo === $valor)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </label>
            <label data-periodos="dia semana" @if (! in_array($periodo, ['dia', 'semana'], true)) hidden @endif>Fecha de referencia
                <input type="date" name="fecha" value="{{ $fecha->toDateString() }}" class="block rounded border p-2">
            </label>
            <label data-periodos="mes" @if ($periodo !== 'mes') hidden @endif>Mes
                <select name="mes" class="block rounded border p-2">
                    @foreach (range(1, 12) as $numeroMes)
                        <option value="{{ $numeroMes }}" @selected($mes === $numeroMes)>{{ $fecha->copy()->startOfYear()->month($numeroMes)->locale('es')->isoFormat('MMMM') }}</option>
                    @endforeach
                </select>
            </label>
            <label data-periodos="mes anio" @if (! in_array($periodo, ['mes', 'anio'], true)) hidden @endif>Año
                <input type="number" name="anio" min="2000" max="9999" value="{{ $anio }}" class="block rounded border p-2">
            </label>
            <button class="button button-primary">Generar reporte</button>
        </form>
        @php($parametrosExportacion = request()->except(['page', 'formato']))
        <div class="flex flex-wrap gap-2">
            <a class="button button-secondary" href="{{ route('coordinacion.reportes-incidencias', $parametrosExportacion + ['formato' => 'excel']) }}">Descargar Excel editable (.csv)</a>
            <a class="button button-secondary" href="{{ route('coordinacion.reportes-incidencias', $parametrosExportacion + ['formato' => 'pdf']) }}" target="_blank" rel="noopener">Ver / guardar PDF</a>
        </div>
    </section
    <section class="module-panel" aria-labelledby="incidencias-resultado">
        <h2 id="incidencias-resultado" class="module-panel-title">
            @include('partials.inicio-icono', ['icono' => 'reportes', 'clase' => 'size-5'])
            <strong>{{ $titulo }}</strong> <span class="module-count">{{ $solicitudes->count() }} incidencias</span>
        </h2>
        <div class="warehouse-table-wrap rounded-xl border border-slate-200 bg-white" role="region" aria-label="Reporte de incidencias" tabindex="0">
            <table class="warehouse-table warehouse-movements-table">
                <thead><tr>@foreach ($encabezados as $encabezado)<th>{{ $encabezado }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($filas as $fila)
                        <tr>@foreach ($fila as $valor)<td>{{ $valor ?? '—' }}</td>@endforeach</tr>
                    @empty
                        <tr><td class="module-empty" colspan="{{ count($encabezados) }}">
                            @include('partials.estado-vacio-icono', ['figura' => 'requisiciones'])
                            No hay incidencias en este periodo.
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section
@endsection

@push('scripts')
    <script src="{{ asset('mantresc-filtro-incidencias.js') }}" defer></script>
@endpush
