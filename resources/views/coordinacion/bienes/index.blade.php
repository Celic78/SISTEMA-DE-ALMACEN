@extends('layouts.private')

@section('title', 'Inventario del espacio')

@push('styles')
    <style>
        .warehouse-table.space-register { width: auto; min-width: 0; max-width: 100%; }
        .space-register :is(th, td) {
            padding: .35rem .5rem;
            border-inline-end: 1px solid var(--line);
            vertical-align: top;
        }
        .space-register :is(th, td):nth-child(4) { max-width: 13rem; }
        .space-register :is(th, td):nth-child(6) { max-width: 16rem; }
        .space-register :is(th, td):last-child { max-width: 12rem; }
        .space-register .button { padding: .35rem .5rem; font-size: .875rem; }
        .space-register thead th { background: var(--sidebar); color: var(--sidebar-text); }
        .space-register tbody tr:nth-child(even) { background: var(--input-fill); }
    </style>
@endpush

@section('content')
    <a class="underline" href="{{ route('coordinacion.ubicaciones') }}">Volver a Edificios y espacios</a>
    <h1 class="mt-2 text-2xl font-bold">{{ $espacio->nombre_espacio }}</h1>
    <p class="mb-4 text-slate-600">{{ $espacio->edificio->nombre }} · Inventario del espacio</p>
    @include('partials.alerts')

    @if ($espacio->edificio->baja_en === null)
        <details class="my-4 rounded-xl border border-slate-200 bg-white p-4" @if ($errors->any()) open @endif>
            <summary class="cursor-pointer font-bold">Registrar un bien</summary>
            <form class="mt-4 grid gap-3" method="POST" action="{{ route('coordinacion.bienes.store', $espacio) }}">
                @csrf
                @include('coordinacion.bienes.campos')
                <div><button class="button button-primary">Guardar bien</button></div>
            </form>
        </details>

    @else
        <p class="registration-notice">Edificio dado de baja.</p>
    @endif

    <form method="GET" action="{{ route('coordinacion.bienes.index', $espacio) }}" role="search" class="mb-4 flex flex-wrap items-end gap-3">
        <label class="material-search-box">
            <span>Buscar por nombre, código, tipo, serie o ubicación</span>
            <span class="material-search-input">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                    <circle cx="10.5" cy="10.5" r="6.5" />
                    <path d="m15.5 15.5 4.5 4.5" />
                </svg>
                <input type="search" name="buscar" maxlength="100" value="{{ $buscar }}">
            </span>
        </label>
        @if ($estado === 'baja')
            <input type="hidden" name="estado" value="baja">
        @endif
        <button type="submit" class="button button-secondary">Buscar</button>
        @if ($buscar !== '')
            <a class="button button-secondary" href="{{ route('coordinacion.bienes.index', [$espacio, 'estado' => $estado === 'baja' ? 'baja' : null]) }}">Limpiar búsqueda</a>
        @endif
        @if ($estado === 'baja')
            <a class="button button-secondary" href="{{ route('coordinacion.bienes.index', $espacio) }}">Ver activos</a>
        @else
            <a class="button button-secondary" href="{{ route('coordinacion.bienes.index', [$espacio, 'estado' => 'baja']) }}">Ver dados de baja</a>
        @endif
    </form>

    <div class="warehouse-table-wrap rounded-xl border border-slate-200 bg-white" role="region" aria-label="Inventario del espacio" tabindex="0">
        <table class="warehouse-table space-register">
            <thead>
                <tr>
                    <th scope="col">N.º de serie institucional</th>
                    <th scope="col">Nombre del artículo</th>
                    <th scope="col">Tipo</th>
                    <th scope="col">Ubicación exacta</th>
                    <th scope="col">Estado</th>
                    <th scope="col">Observaciones</th>
                    <th scope="col">Ficha</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bienes as $registro)
                    <tr>
                        <td class="whitespace-nowrap">{{ $registro->numero_serie }}</td>
                        <th scope="row">{{ $registro->nombre }}</th>
                        <td>{{ $registro->tipo }}</td>
                        <td>{{ $registro->ubicacion_interna }}</td>
                        <td>{{ \App\Models\BienEspacio::ESTADOS[$registro->estado] ?? $registro->estado }}</td>
                        <td class="whitespace-pre-line">{{ $registro->observaciones ?: '—' }}</td>
                        <td>
                            <div class="flex flex-wrap gap-2">
                                <a class="button button-secondary" href="{{ route('coordinacion.bienes.edit', [$espacio, $registro]) }}">Editar ficha</a>
                                @if ($registro->estado !== 'baja')
                                    @include('coordinacion.confirmar-baja', [
                                        'accion' => 'Eliminar artículo',
                                        'destino' => route('coordinacion.bienes.destroy', [$espacio, $registro]),
                                        'consecuencia' => 'El artículo saldrá del inventario activo y de los nuevos reportes.',
                                        'nombre' => $registro->nombre,
                                    ])
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">{{ $buscar === '' && $estado === '' ? 'No hay artículos activos en este espacio.' : 'No hay artículos que coincidan con los filtros.' }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
