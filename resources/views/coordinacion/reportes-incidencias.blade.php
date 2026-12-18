@extends('layouts.private')

@section('title', 'Reportes de incidencias')

@section('content')
    <h1 class="mb-2 text-2xl font-bold">Reportes de incidencias</h1>
    <p class="mb-4">Consulta las incidencias registradas por día, semana, mes o año.</p>
    @include('partials.alerts')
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
        <label>Edificio
            <select name="id_edificio" class="block rounded border p-2">
                <option value="">Todos los edificios</option>
                @foreach ($edificios as $edificio)
                    <option value="{{ $edificio->getKey() }}" @selected((string) request('id_edificio') === (string) $edificio->getKey())>{{ $edificio->nombre }}{{ $edificio->baja_en ? ' (archivado)' : '' }}</option>
                @endforeach
            </select>
        </label>
        <label>Área o espacio
            <select name="id_espacio" class="block rounded border p-2">
                <option value="">Todas las áreas y espacios</option>
                @foreach ($espaciosCatalogo as $opcion)
                    <option value="{{ $opcion->getKey() }}" data-building="{{ $opcion->id_edificio }}" @selected((string) request('id_espacio') === (string) $opcion->getKey())>{{ $opcion->ruta_completa }}</option>
                @endforeach
            </select>
        </label>
        <button class="button button-primary">Generar reporte</button>
    </form>
    @php($parametrosExportacion = request()->except(['page', 'formato']))
    <div class="mb-4 flex flex-wrap gap-2">
        <a class="button button-secondary" href="{{ route('coordinacion.reportes-incidencias', $parametrosExportacion + ['formato' => 'excel']) }}">Descargar Excel editable (.csv)</a>
        <a class="button button-secondary" href="{{ route('coordinacion.reportes-incidencias', $parametrosExportacion + ['formato' => 'pdf']) }}" target="_blank" rel="noopener">Ver / guardar PDF</a>
    </div>
    <p class="mb-3"><strong>{{ $titulo }}</strong> · {{ $solicitudes->count() }} incidencias</p>
    <div class="warehouse-table-wrap rounded-xl border border-slate-200 bg-white" role="region" aria-label="Reporte de incidencias" tabindex="0">
        <table class="warehouse-table warehouse-movements-table">
            <thead><tr>@foreach ($encabezados as $encabezado)<th>{{ $encabezado }}</th>@endforeach</tr></thead>
            <tbody>
                @forelse ($filas as $fila)
                    <tr>@foreach ($fila as $valor)<td>{{ $valor ?? '—' }}</td>@endforeach</tr>
                @empty
                    <tr><td colspan="{{ count($encabezados) }}">No hay incidencias en este periodo.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <script>
        const filtroIncidencias = document.getElementById('filtro-incidencias-periodo');
        const periodoIncidencias = filtroIncidencias.elements.periodo;
        const actualizarCamposIncidencias = () => filtroIncidencias.querySelectorAll('[data-periodos]').forEach((campo) => {
            campo.hidden = !campo.dataset.periodos.split(' ').includes(periodoIncidencias.value);
            campo.querySelector('input, select').disabled = campo.hidden;
        });
        periodoIncidencias.addEventListener('change', actualizarCamposIncidencias);
        actualizarCamposIncidencias();
        const edificioIncidencias = filtroIncidencias.elements.id_edificio;
        const espacioIncidencias = filtroIncidencias.elements.id_espacio;
        const filtrarEspaciosIncidencias = () => {
            const edificio = edificioIncidencias.value;
            for (const opcion of espacioIncidencias.options) {
                opcion.hidden = Boolean(edificio && opcion.dataset.building && opcion.dataset.building !== edificio);
            }
            if (espacioIncidencias.selectedOptions[0]?.hidden) {
                espacioIncidencias.value = '';
            }
        };
        edificioIncidencias.addEventListener('change', filtrarEspaciosIncidencias);
        filtrarEspaciosIncidencias();
    </script>
@endsection
