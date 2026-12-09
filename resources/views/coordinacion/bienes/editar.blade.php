@extends('layouts.private')

@section('title', 'Editar ficha del bien')

@section('content')
    <a class="underline" href="{{ route('coordinacion.bienes.index', $espacio) }}">Volver al inventario del espacio</a>
    <h1 class="mt-2 text-2xl font-bold">Editar {{ $bien->nombre }}</h1>
    <p class="mb-4 text-slate-600">{{ $espacio->edificio->nombre }} · {{ $espacio->nombre_espacio }}</p>
    @include('partials.alerts')

    <form class="grid gap-3 rounded-xl border border-slate-200 bg-white p-4" method="POST" action="{{ route('coordinacion.bienes.update', [$espacio, $bien]) }}">
        @csrf
        @method('PATCH')
        <label class="grid gap-1">Edificio y espacio
            <select class="rounded border p-2" name="id_espacio_destino" required>
                @foreach ($edificios as $edificio)
                    <optgroup label="{{ $edificio->nombre }}">
                        @foreach ($edificio->espacios as $opcion)
                            @continue($edificio->baja_en !== null && ! $opcion->is($espacio))
                            <option value="{{ $opcion->getKey() }}" @selected((string) old('id_espacio_destino', $espacio->getKey()) === (string) $opcion->getKey())>
                                {{ $edificio->nombre }} · {{ $opcion->nombre_espacio }}{{ $opcion->is($espacio) ? ' (actual)' : '' }}
                            </option>
                        @endforeach
                    </optgroup>
                @endforeach
            </select>
            <small>Si cambias de espacio, se asignará una nueva serie institucional. Revisa también la ubicación exacta.</small>
        </label>
        @include('coordinacion.bienes.campos')
        <div><button class="button button-primary">Guardar cambios</button></div>
    </form>
@endsection