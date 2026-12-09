@extends('layouts.private')

@section('title', 'Inventario del espacio')

@section('content')
    <a class="underline" href="{{ route('coordinacion.ubicaciones') }}">Volver a Edificios y espacios</a>
    <h1 class="mt-2 text-2xl font-bold">{{ $espacio->nombre_espacio }}</h1>
    <p class="mb-4 text-slate-600">{{ $espacio->edificio->nombre }} · Inventario del espacio</p>
    @include('partials.alerts')

    <details class="my-4 rounded-xl border border-slate-200 bg-white p-4" @if ($errors->any()) open @endif>
        <summary class="cursor-pointer font-bold">Registrar un bien</summary>
        <form class="mt-4 grid gap-3" method="POST" action="{{ route('coordinacion.bienes.store', $espacio) }}">
            @csrf
            @include('coordinacion.bienes.campos')
            <div><button class="button button-primary">Guardar bien</button></div>
        </form>
    </details>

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
        <label class="grid gap-1">Estado
            <select name="estado" class="rounded border p-2">
                <option value="">Todos los estados</option>
                @foreach (\App\Models\BienEspacio::ESTADOS as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($estado === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="button button-secondary">Buscar</button>
        @if ($buscar !== '' || $estado !== '')
            <a class="button button-secondary" href="{{ route('coordinacion.bienes.index', $espacio) }}">Limpiar filtros</a>
        @endif
    </form>

    @if ($bienes->isNotEmpty())
        <div class="warehouse-table-wrap mb-4 rounded-xl border border-slate-200 bg-white" role="region" aria-label="Inventario del espacio" tabindex="0">
            <table class="warehouse-table">
                <thead>
                    <tr>
                        <th scope="col">Código de inventario</th>
                        <th scope="col">Bien</th>
                        <th scope="col">Tipo</th>
                        <th scope="col">Ubicación exacta</th>
                        <th scope="col">Estado</th>
                        <th scope="col">Ficha</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($bienes as $registro)
                        <tr>
                            <th scope="row">{{ $registro->codigo_inventario }}</th>
                            <td>{{ $registro->nombre }}</td>
                            <td>{{ $registro->tipo }}</td>
                            <td>{{ $registro->ubicacion_interna }}</td>
                            <td>{{ \App\Models\BienEspacio::ESTADOS[$registro->estado] }}</td>
                            <td>
                                <a class="button button-secondary" href="{{ route('coordinacion.bienes.edit', [$espacio, $registro]) }}">Editar ficha</a>
                                @if ($registro->marca || $registro->modelo || $registro->numero_serie || $registro->observaciones)
                                    <details class="mt-2">
                                        <summary>Detalles</summary>
                                        <dl class="mt-2 grid gap-2">
                                            @if ($registro->marca)<div><dt class="font-semibold">Marca</dt><dd>{{ $registro->marca }}</dd></div>@endif
                                            @if ($registro->modelo)<div><dt class="font-semibold">Modelo</dt><dd>{{ $registro->modelo }}</dd></div>@endif
                                            @if ($registro->numero_serie)<div><dt class="font-semibold">Número de serie</dt><dd>{{ $registro->numero_serie }}</dd></div>@endif
                                            @if ($registro->observaciones)<div><dt class="font-semibold">Observaciones</dt><dd class="whitespace-pre-line">{{ $registro->observaciones }}</dd></div>@endif
                                        </dl>
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p>{{ $buscar === '' && $estado === '' ? 'Aún no hay bienes registrados en este espacio.' : 'No hay bienes que coincidan con los filtros.' }}</p>
    @endif
    {{ $bienes->links() }}
@endsection
