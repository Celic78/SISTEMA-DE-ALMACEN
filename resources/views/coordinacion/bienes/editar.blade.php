@extends('layouts.private')

@section('title', 'Editar ficha del bien')

@section('content')
    <a class="button button-secondary sticky-back" href="{{ route('coordinacion.bienes.index', $espacio) }}"><span aria-hidden="true">←</span> Volver</a>
    <h1 class="mt-2 text-2xl font-bold">Editar {{ $bien->nombre }}</h1>
    <p class="mb-4 text-slate-600">{{ $espacio->edificio->nombre }} · {{ $espacio->nombre_espacio }}</p>
    @include('partials.alerts')

    <form class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4" method="POST" action="{{ route('coordinacion.bienes.update', [$espacio, $bien]) }}">
        @csrf
        @method('PATCH')
        <div class="grid gap-1" data-material-picker data-space-picker>
            <label for="espacio-destino" id="etiqueta-espacio-destino">Edificio o área externa y espacio</label>
            <select id="espacio-destino" data-material-select class="rounded border p-2" name="id_espacio_destino" required>
                @foreach ($edificios as $edificio)
                    <optgroup label="{{ $edificio->es_area_externa ? 'Área externa · ' : '' }}{{ $edificio->nombre }}">
                        @foreach ($espaciosCatalogo->where('id_edificio', $edificio->getKey()) as $opcion)
                            @continue($edificio->baja_en !== null && (int) $opcion->getKey() !== (int) $espacio->getKey())
                            <option value="{{ $opcion->getKey() }}" @selected((string) old('id_espacio_destino', $espacio->getKey()) === (string) $opcion->getKey())>
                                {{ $opcion->ruta_catalogo }}{{ (int) $opcion->getKey() === (int) $espacio->getKey() ? ' (actual)' : '' }}
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <details class="material-dropdown" data-material-dropdown hidden>
                <summary class="button button-secondary" aria-describedby="etiqueta-espacio-destino"></summary>
                <div class="material-dropdown-panel">
                    <input type="search" data-material-search maxlength="100" autocomplete="off" aria-label="Buscar edificio o espacio" placeholder="Buscar edificio o espacio">
                    <p class="material-search-status" data-material-search-status role="status"></p>
                    <div class="material-dropdown-options"></div>
                </div>
            </details>
            <small>Si cambias de espacio, se asignará una nueva serie institucional. Revisa también la ubicación exacta.</small>
        </div>
        @include('coordinacion.bienes.campos')
        <div><button class="button button-primary">Guardar cambios</button></div>
    </form>
@endsection
@push('scripts')
    <script src="{{ asset('mantresc-materiales.js').'?v=7' }}" defer></script>
@endpush
