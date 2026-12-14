@extends('layouts.private')

@section('title', 'Reportes asignados · '.$tecnico->name)

@section('content')
    <a class="button button-secondary sticky-back mb-4" href="{{ route('coordinacion.cuadrillas') }}">← Volver a cuadrillas</a>
    <h1 class="mb-2 text-2xl font-bold">Reportes de {{ $tecnico->name }}</h1>
    <p class="mb-5">Turno: <strong>{{ match ($turno) { 'matutino' => 'Matutino · 07:00–13:00', 'vespertino' => 'Vespertino · 13:00–19:00', default => 'Sin turno asignado' } }}</strong></p>

    <div class="grid gap-4">
        @forelse ($ordenes as $orden)
            @php
                $solicitud = $orden->solicitud;
                $estado = match ($orden->estado) {
                    'requiere_aprobacion' => 'Requiere autorización',
                    'asignada' => 'Asignada',
                    'aprobada' => 'Aprobada',
                    'en_proceso' => 'En proceso',
                    'en_espera' => 'En espera',
                    'en_pruebas' => 'En pruebas',
                    'resuelta' => 'Resuelta',
                    'concluida' => 'Concluida',
                    'cerrada' => 'Cerrada',
                    default => ucfirst(str_replace('_', ' ', (string) $orden->estado)),
                };
                $espacio = $solicitud?->espacio;
            @endphp
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="font-bold">Orden #{{ $orden->id_orden }} · {{ $espacio?->nombre_espacio ?? $solicitud?->ubicacion_libre ?? 'Ubicación no indicada' }}</h2>
                @if ($espacio?->edificio)<p>{{ $espacio->edificio->nombre_edificio }}</p>@endif
                <p><strong>Estado:</strong> {{ $estado }}</p>
                <p><strong>Reporte recibido:</strong> {{ $solicitud?->fecha_hallazgo?->timezone('America/Mexico_City')->format('d/m/Y H:i') ?? 'Sin fecha registrada' }}</p>
                <p><strong>Asignado:</strong> {{ $orden->fecha_asignacion?->timezone('America/Mexico_City')->format('d/m/Y H:i') ?? 'Sin fecha registrada' }}</p>
                @if ($orden->fecha_inicio)<p><strong>Inicio de atención:</strong> {{ $orden->fecha_inicio->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</p>@endif
                @if ($orden->fecha_fin)<p><strong>Finalizado:</strong> {{ $orden->fecha_fin->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</p>@endif
                @if ($solicitud?->categoria)<p><strong>Tipo de reporte:</strong> {{ $solicitud->categoria->nombre_categoria ?? 'Mantenimiento' }}</p>@endif
                @if ($solicitud?->descripcion_falla)<p class="mt-2">{{ $solicitud->descripcion_falla }}</p>@endif
                @if ($orden->horas_estimadas_sla)<p><strong>Tiempo estimado:</strong> {{ $orden->horas_estimadas_sla }} horas</p>@endif
                @if ($orden->id_tecnico_apoyo === $tecnico->id)<p><strong>Participación:</strong> Técnico de apoyo</p>@endif
            </article>
        @empty
            <p>Este técnico no tiene reportes asignados.</p>
        @endforelse
    </div>
    <div class="mt-4">{{ $ordenes->links() }}</div>
@endsection
