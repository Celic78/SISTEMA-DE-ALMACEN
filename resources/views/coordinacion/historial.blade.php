@extends('layouts.private')

@section('title', 'Historial de reportes')

@section('content')
    <h1 class="mb-4 text-2xl font-bold">Historial de reportes</h1>
    <div class="mb-5 flex">
        <a class="button button-secondary sticky-back" href="{{ route('coordinacion.index') }}">← Volver a Incidencias</a>
    </div>

    <form method="GET" action="{{ route('coordinacion.historial') }}" class="mb-4 flex flex-wrap items-end gap-3">
        <label>Folio <input name="folio" type="number" min="1" value="{{ request('folio') }}" class="block rounded border p-2"></label>
        <label>Mes del reporte <input name="mes" type="month" value="{{ request('mes') }}" class="block rounded border p-2"></label>
        <button class="button button-secondary">Buscar</button>
    </form>

    @php
        $parametrosExportacion = request()->except(['page', 'formato']);
    @endphp
    <div class="mb-5 flex flex-wrap gap-2">
        <a class="button button-secondary" href="{{ route('coordinacion.historial', $parametrosExportacion + ['formato' => 'excel']) }}">Descargar Excel editable (.csv)</a>
        <a class="button button-secondary" href="{{ route('coordinacion.historial', $parametrosExportacion + ['formato' => 'pdf']) }}" target="_blank" rel="noopener">Generar PDF / Imprimir</a>
    </div>

    <div class="grid gap-4">
        @forelse ($ordenes as $orden)
            @php
                $solicitud = $orden->solicitud;
                $ubicacion = $solicitud->ubicacion_libre ?? collect([
                    $solicitud->espacio?->edificio?->nombre,
                    $solicitud->espacio?->nombre_espacio,
                ])->filter()->join(' · ');
            @endphp
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="mb-2 font-semibold">{{ $orden->estado === 'cancelada' ? 'Reporte desactivado' : 'Trabajo finalizado' }}</p>
                <h2 class="font-bold">Orden #{{ $orden->getKey() }} · {{ $ubicacion }}</h2>
                <p>{{ \Illuminate\Support\Str::limit($solicitud->descripcion_falla, 140) }}</p>
                <details class="mt-2">
                    <summary class="cursor-pointer font-semibold">Ver reporte completo</summary>
                    <div class="mt-3 grid gap-2">
                        <p>Folio del reporte #{{ $solicitud->getKey() }}</p>
                        @if ($solicitud->created_at)
                            <p>Registrado el {{ $solicitud->created_at->copy()->setTimezone('America/Mexico_City')->format('d/m/Y H:i') }}</p>
                        @endif
                        @if ($solicitud->bien_reportado)<p>Bien afectado: {{ $solicitud->bien_reportado }}</p>@endif
                        <p>{{ $solicitud->descripcion_falla }}</p>
                        @if ($solicitud->evidencia_url)
                            @include('partials.fotografia-evidencia', ['url' => \App\Services\EvidenciaService::urlVisible($solicitud->evidencia_url, route('evidencias.solicitud', $solicitud)), 'etiqueta' => 'Ver fotografía del reporte'])
                        @endif
                        @if ($orden->motivo_desactivacion)<p>Motivo de desactivación: {{ $orden->motivo_desactivacion }}</p>@endif
                        @if ($orden->tecnico)<p>Responsable: {{ $orden->tecnico->name }}</p>@endif
                        @if ($orden->fecha_fin)
                            <p>Finalizado el {{ $orden->fecha_fin->copy()->setTimezone('America/Mexico_City')->format('d/m/Y H:i') }}</p>
                        @endif
                        @if ($orden->reporteFinal?->resumen_ejecutivo)<p>{{ $orden->reporteFinal->resumen_ejecutivo }}</p>@endif
                        @foreach ($orden->evidenciasCierre as $evidencia)
                            @php
                                $url = \App\Services\EvidenciaService::urlVisible($evidencia->url_archivo, route('evidencias.cierre', $evidencia));
                            @endphp
                            @if ($evidencia->tipo === 'fotografia')
                                @include('partials.fotografia-evidencia', ['url' => $url, 'etiqueta' => 'Fotografía de cierre '.$loop->iteration])
                            @else
                                <a class="underline" href="{{ $url }}">Ver evidencia de cierre {{ $loop->iteration }}</a>
                            @endif
                        @endforeach
                    </div>
                </details>
            </article>
        @empty
            <p>No hay reportes desactivados ni trabajos finalizados para esta búsqueda.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $ordenes->links() }}</div>
@endsection
