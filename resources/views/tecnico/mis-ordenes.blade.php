@extends('layouts.private')

@section('title', 'Trabajo asignado')

@section('content')
    <h1 class="mb-4 text-2xl font-bold">{{ match (request('estado')) {
        'terminadas' => 'Trabajos terminados',
        'proceso' => 'Proceso de trabajo',
        default => 'Órdenes asignadas',
    } }}</h1>
    @include('partials.alerts')
    @if (in_array(request('estado'), ['proceso', 'terminadas'], true))
        <a class="button button-secondary sticky-back mb-4" href="{{ route('cuadrillas.index') }}">← Volver a órdenes asignadas</a>
    @endif
    <div class="grid gap-4" data-live-panel>
        @forelse ($ordenes as $orden)
            <article id="orden-{{ $orden->getKey() }}" data-live-key="orden-{{ $orden->getKey() }}" class="rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="font-bold">Orden #{{ $orden->getKey() }} · {{ $orden->solicitud?->ubicacion_libre ?? $orden->solicitud?->espacio?->nombre_espacio }}</h2>
                @if ($orden->solicitud?->bien_reportado)<p>Bien afectado: {{ $orden->solicitud->bien_reportado }}</p>@endif
                <p>{{ $orden->solicitud?->descripcion_falla }}</p>
                <p>Estado: {{ str_replace('_', ' ', $orden->estado) }}</p>
                @include('partials.estado-material-orden')
                @if ($companero = $orden->nombreCompaneroTecnico((int) auth()->id()))
                    <p class="font-bold">Trabajarás con {{ $companero }}</p>
                @endif
                @if ($orden->fecha_asignacion)<p>Asignación: {{ $orden->fecha_asignacion->format('d/m/Y H:i') }}</p>@endif
                @if ($orden->fecha_inicio)<p>Inicio: {{ $orden->fecha_inicio->format('d/m/Y H:i') }}</p>@endif
                @if ($orden->fecha_fin)<p>Terminado el <time datetime="{{ $orden->fecha_fin->toIso8601String() }}">{{ $orden->fecha_fin->format('d/m/Y H:i') }}</time></p>@endif
                @if ($orden->solicitud?->evidencia_url)
                    @include('partials.fotografia-evidencia', ['url' => \App\Services\EvidenciaService::urlVisible($orden->solicitud->evidencia_url, route('evidencias.solicitud', $orden->solicitud)), 'etiqueta' => 'Ver fotografía del reporte'])
                @endif
                @foreach ($orden->evidenciasCierre as $evidencia)
                    @if ($evidencia->tipo === 'fotografia')
                        @include('partials.fotografia-evidencia', ['url' => \App\Services\EvidenciaService::urlVisible($evidencia->url_archivo, route('evidencias.cierre', $evidencia)), 'etiqueta' => 'Evidencia de cierre '.$loop->iteration])
                    @else
                        <a class="underline" href="{{ \App\Services\EvidenciaService::urlVisible($evidencia->url_archivo, route('evidencias.cierre', $evidencia)) }}">Evidencia de cierre {{ $loop->iteration }}</a>
                    @endif
                @endforeach
                @if ((int) $orden->id_tecnico_apoyo === (int) auth()->id())
                    <p class="mt-2 font-bold">Asignación de apoyo</p>
                @else
                @if (in_array($orden->estado, ['asignada', 'aprobada'], true))
                    <section class="technical-order-actions">
                        <h3>Aceptar orden</h3>
                        <form method="POST" action="{{ route('cuadrillas.estimar') }}" class="grid gap-3">
                            @csrf
                            <input type="hidden" name="id_orden" value="{{ $orden->getKey() }}">
                            <label class="technical-order-estimate">Tiempo estimado (horas)
                                <input class="block w-full rounded border p-2" name="horas_estimadas_sla" type="number" min="1" max="168" required>
                            </label>
                            <div><button class="button button-primary" type="submit" formnovalidate>Aceptar sin material</button></div>
                            <details class="technical-order-material">
                                <summary>Solicitar material al aceptar</summary>
                                @if ($materiales->isEmpty())
                                    <p>Almacén todavía no ha registrado artículos en el catálogo.</p>
                                @else
                                    @include('tecnico.materiales-formulario', ['materialObligatorio' => false])
                                    <button type="submit" class="button button-secondary" data-envia-requisicion formaction="{{ route('cuadrillas.material', $orden) }}">Aceptar y enviar solicitud a Almacén</button>
                                @endif
                            </details>
                        </form>
                    </section>
                @elseif (in_array($orden->estado, ['en_proceso', 'en_espera', 'en_pruebas'], true))
                    <form method="POST" action="{{ route('cuadrillas.actualizar') }}" enctype="multipart/form-data" class="mt-3 grid gap-2">
                        @csrf
                        <input type="hidden" name="id_orden" value="{{ $orden->getKey() }}">
                        <label>Avance
                            <select class="block rounded border p-2" name="estado" required>
                                <option value="en_proceso">En proceso</option>
                                <option value="en_espera">En espera</option>
                                <option value="en_pruebas">En pruebas</option>
                                @php($suministros = $estadosMaterial->get($orden->getKey(), collect()))
                                <option value="resuelta" @disabled($suministros->hasAny(['Pendiente de aprobación', 'Aprobada · Pendiente de recoger']))>Solucionado</option>
                            </select>
                        </label>
                        @if ($suministros->hasAny(['Pendiente de aprobación', 'Aprobada · Pendiente de recoger']))
                            <p>Almacén debe resolver las requisiciones pendientes antes del cierre.</p>
                        @elseif ($suministros->hasAny(['Material no recogido', 'Cancelada']))
                            <p>Para cerrar, explica cómo resolviste la falla sin el material cancelado o no recogido (mínimo 10 caracteres).</p>
                        @endif
                        <label>Comentarios <input class="block w-full rounded border p-2" name="comentarios" maxlength="1000"></label>
                        @include('partials.adjuntar-evidencia', [
                            'etiqueta' => 'Archivos de cierre',
                            'campo' => 'evidencias[]',
                            'formatos' => 'image/jpeg,image/png,image/webp,video/mp4,video/webm',
                            'multiple' => true,
                        ])
                        <button class="button button-primary justify-self-start">Guardar avance</button>
                    </form>
                @endif
                @if (in_array($orden->estado, ['en_proceso', 'en_espera'], true))
                    <details class="technical-order-material mt-3">
                        <summary>Solicitar material</summary>
                        @if ($materiales->isEmpty())
                            <p>Almacén todavía no ha registrado artículos en el catálogo.</p>
                        @else
                            <form method="POST" action="{{ route('cuadrillas.material', $orden) }}">
                                @csrf
                                @include('tecnico.materiales-formulario', ['materialObligatorio' => true])
                                <button type="submit" class="button button-secondary" data-envia-requisicion>Enviar solicitud a Almacén</button>
                            </form>
                        @endif
                    </details>
                @endif
                @if (in_array($orden->estado, ['asignada', 'aprobada', 'en_proceso', 'en_espera', 'en_pruebas'], true))
                    @include('almacen.solicitud-manual', [
                        'destino' => route('cuadrillas.material.fuera-catalogo', $orden),
                        'etiqueta' => 'Solicitar material fuera del catálogo',
                    ])
                @endif
                @endif
            </article>
        @empty
            <p data-live-key="empty">{{ match (request('estado')) {
                'terminadas' => 'Todavía no tienes trabajos terminados.',
                'proceso' => 'Todavía no tienes trabajos en proceso.',
                default => 'Todavía no tienes órdenes asignadas.',
            } }}</p>
        @endforelse
    </div>
    {{ $ordenes->links() }}
@endsection

@push('scripts')
    <script src="{{ asset('mantresc-materiales.js').'?v=7' }}" defer></script>
@endpush
