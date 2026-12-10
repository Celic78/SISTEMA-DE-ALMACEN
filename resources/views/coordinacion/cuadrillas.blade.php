@extends('layouts.private')

@section('title', 'Cuadrillas')

@section('content')
    <header class="module-heading">
        <span class="module-heading-icon">
            @include('partials.inicio-icono', ['icono' => 'cuadrillas'])
        </span>
        <div class="module-heading-copy">
            <h1>Cuadrillas</h1>
        </div>
        @include('partials.ilustracion-modulo', ['figura' => 'cuadrillas', 'detalle' => 'proceso'])
    </header>
    @include('partials.alerts')
    @include('coordinacion.buscar-persona', ['rutaDirectorio' => 'coordinacion.cuadrillas'])
    <div class="grid gap-4">
        @forelse ($tecnicos as $tecnico)
            @php($perfil = $tecnico->roles->firstWhere('nombre_rol', 'Tecnico')->pivot)
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="font-bold">{{ $tecnico->name }}</h2>
                <p>{{ $tecnico->email }} · {{ $tecnico->estado_registro === 'desactivado' ? 'Cuenta desactivada' : 'Cuenta activa' }}</p>
                @include('coordinacion.estado-cuenta', ['cuenta' => $tecnico])
                @if ($tecnico->estado_registro === 'aprobado')
                    <form method="POST" action="{{ route('coordinacion.cuadrillas.actualizar', $tecnico) }}" class="mt-3 flex flex-wrap items-end gap-3">
                        @csrf
                        @method('PATCH')
                        <label>Turno
                            <select class="block rounded border p-2" name="turno_tecnico" required>
                                <option value="">Selecciona un turno</option>
                                <option value="matutino" @selected($perfil->turno_tecnico === 'matutino')>Matutino · 07:00–13:00</option>
                                <option value="vespertino" @selected($perfil->turno_tecnico === 'vespertino')>Vespertino · 13:00–19:00</option>
                            </select>
                        </label>
                        <button class="button button-primary" type="submit">Guardar turno</button>
                    </form>
                @endif
            </article>
        @empty
            <p class="module-empty">
                @include('partials.estado-vacio-icono', ['figura' => 'cuadrillas'])
                {{ $buscar === '' ? 'No hay técnicos registrados en cuadrillas.' : 'No hay técnicos que coincidan con la búsqueda.' }}</p>
        @endforelse
    </div>
    {{ $tecnicos->links() }}
@endsection
