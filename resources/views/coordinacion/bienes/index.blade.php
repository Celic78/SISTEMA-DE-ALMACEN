@extends('layouts.private')

@section('title', 'Inventario del espacio')

@include('coordinacion.tabla-compacta-estilos')

@section('content')
    <a class="button button-secondary sticky-back" href="{{ route('coordinacion.ubicaciones') }}"><span aria-hidden="true">←</span> Volver</a>
    <h1 class="mt-2 text-2xl font-bold">{{ $espacio->nombre_espacio }}</h1>
    <p class="mb-4 text-slate-600">{{ $espacio->edificio->nombre }} · Inventario del espacio</p>
    @php
        $cantidades = $espacio->cantidadesMobiliario();
    @endphp
    @if ($cantidades)
        <section class="mb-4 rounded-xl border border-slate-200 bg-white p-4">
            <h2 class="font-bold">Cantidades aproximadas por espacio</h2>
            <dl class="mt-2 grid gap-3 sm:grid-cols-2">
                @foreach ($cantidades as $nombre => $cantidad)
                    <div>
                        <dt class="text-sm">{{ $nombre }}</dt>
                        <dd class="font-bold">{{ $cantidad }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @elseif ($espacio->referencia_bienes)
        <p class="mb-4">{{ $espacio->referencia_bienes }}</p>
    @endif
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
            <span>Buscar por nombre, código o tipo</span>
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

    <div class="warehouse-table-wrap compact-register rounded-xl border border-slate-200 bg-white" role="region" aria-label="Inventario del espacio" tabindex="0">
        <table class="warehouse-table space-register">
            <thead>
                <tr>
                    <th scope="col">N.º de serie institucional</th>
                    <th scope="col">Nombre del artículo</th>
                    <th scope="col">Tipo</th>
                    <th scope="col">Estado</th>
                    <th scope="col">Observaciones</th>
                    <th scope="col">Ficha</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bienes as $registro)
                    @php
                        $serie = $registro->numero_serie ?? $registro->codigo_inventario;
                        $numero = \Illuminate\Support\Str::afterLast($serie, '-');
                        $nombreVisible = ctype_digit($numero) && ! str_ends_with($registro->nombre, ' '.$numero)
                            ? $registro->nombre.' '.$numero
                            : $registro->nombre;
                    @endphp
                    <tr>
                        <td class="whitespace-nowrap">{{ $registro->numero_serie }}</td>
                        <th scope="row">{{ $nombreVisible }}</th>
                        <td>{{ $registro->tipo }}</td>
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
                                        'nombre' => $nombreVisible,
                                    ])
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">{{ $buscar === '' && $estado === '' ? 'No hay muebles con código activo en este espacio.' : 'No hay artículos que coincidan con los filtros.' }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
@endsection
