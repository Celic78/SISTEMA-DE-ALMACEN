@extends('layouts.private')

@section('title', 'Actividad del sistema')

@section('content')
    <header class="module-heading">
        <span class="module-heading-icon">
            @include('partials.inicio-icono', ['icono' => 'actividad'])
        </span>
        <div class="module-heading-copy">
            <h1>Actividad de todo el sistema</h1>
        </div>
        @include('partials.ilustracion-modulo', ['figura' => 'actividad', 'detalle' => 'estadisticas'])
    </header>
    <p class="mb-4">El registro automático de operaciones comienza al instalar esta actualización. También se mostrarán las acciones anteriores que ya estén guardadas en la bitácora.</p>
    @include('partials.alerts')
    <form method="GET" action="{{ route('coordinacion.actividad') }}" class="mb-4 flex flex-wrap items-end gap-3" role="search">
        <label>Buscar persona o acción
            <input type="search" name="buscar" value="{{ $buscar }}" maxlength="100" class="block rounded border p-2">
        </label>
        <label>Perfil
            <select name="perfil" class="block rounded border p-2">
                <option value="">Todos los perfiles</option>
                @foreach (['coordinador' => 'Coordinación', 'tecnico' => 'Técnicos', 'almacen' => 'Almacén', 'profesor' => 'Personal docente', 'personal' => 'Personal', 'alumno' => 'Alumnos históricos'] as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($perfil === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </label>
        <label>Desde
            <input type="date" name="desde" value="{{ request('desde') }}" class="block rounded border p-2">
        </label>
        <label>Hasta
            <input type="date" name="hasta" value="{{ request('hasta') }}" class="block rounded border p-2">
        </label>
        <button class="button button-primary">Filtrar</button>
        <a class="button button-secondary" href="{{ route('coordinacion.actividad') }}">Limpiar</a>
    </form>

    <div class="warehouse-table-wrap rounded-xl border border-slate-200 bg-white" role="region" aria-label="Registro de actividad" tabindex="0">
        <table class="warehouse-table warehouse-movements-table">
            <thead><tr><th>Fecha y hora</th><th>Perfil</th><th>Persona</th><th>Acción</th><th>Detalles</th></tr></thead>
            <tbody>
                @forelse ($actividad as $registro)
                    @php($detalle = json_decode((string) $registro->descripcion, true))
                    <tr>
                        <td>{{ $registro->fecha?->copy()->setTimezone('America/Mexico_City')->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $registro->usuario?->area ?: ucfirst((string) ($registro->usuario?->email_tipo ?? 'Cuenta eliminada')) }}</td>
                        <td>{{ $registro->usuario?->name ?? 'Cuenta eliminada' }}</td>
                        <td><strong>{{ str_replace(['.', '_'], [' · ', ' '], $registro->accion) }}</strong>
                            @if (isset($detalle['status_code']))<small class="block">Resultado HTTP {{ $detalle['status_code'] }}</small>@endif
                        </td>
                        <td class="max-w-xl">
                            @if (is_array($detalle))
                                @if (! empty($detalle['ruta']))<small class="block">{{ $detalle['metodo'] ?? '' }} /{{ $detalle['ruta'] }}</small>@endif
                                @if (! empty($detalle['ip']))<small class="block">IP: {{ $detalle['ip'] }}</small>@endif
                                @if (! empty($detalle['parametros']))<pre class="max-h-36 overflow-auto whitespace-pre-wrap text-xs">{{ json_encode($detalle['parametros'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>@endif
                            @else
                                {{ $registro->descripcion }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="module-empty" colspan="5">@include('partials.estado-vacio-icono', ['figura' => 'actividad']) No hay actividad que coincida con los filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $actividad->links() }}</div>
@endsection
