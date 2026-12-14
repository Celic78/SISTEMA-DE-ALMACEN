@extends('layouts.private')

@section('title', 'Cuadrillas')

@section('content')
    <h1 class="mb-4 text-2xl font-bold">Cuadrillas</h1>
    @include('partials.alerts')
    @include('coordinacion.buscar-persona', ['rutaDirectorio' => 'coordinacion.cuadrillas'])
    <div class="grid gap-4">
        @forelse ($tecnicos as $tecnico)
            @php($perfil = $tecnico->roles->firstWhere('nombre_rol', 'Tecnico')->pivot)
            <article class="rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="font-bold"><a href="{{ route('coordinacion.cuadrillas.reportes', $tecnico) }}">{{ $tecnico->name }}</a></h2>
                <p>{{ $tecnico->email }} · {{ $tecnico->estado_registro === 'desactivado' ? 'Cuenta desactivada' : 'Cuenta activa' }}</p>
                @include('coordinacion.estado-cuenta', ['cuenta' => $tecnico])
                @if ($tecnico->estado_registro === 'aprobado')
                    <div class="mt-3 flex flex-wrap items-center gap-3">
                        <p><strong>Turno asignado:</strong>
                            @switch($perfil->turno_tecnico)
                                @case('matutino') Matutino · 07:00–13:00 @break
                                @case('vespertino') Vespertino · 13:00–19:00 @break
                                @default Sin turno asignado
                            @endswitch
                        </p>
                        <button class="button button-secondary" type="button" data-toggle-shift aria-expanded="false">{{ $perfil->turno_tecnico ? 'Cambiar turno' : 'Asignar turno' }}</button>
                    </div>
                    <form method="POST" action="{{ route('coordinacion.cuadrillas.actualizar', $tecnico) }}" class="mt-3 flex flex-wrap items-end gap-3" data-shift-form hidden>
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
                        <button class="button button-secondary" type="button" data-cancel-shift>Cancelar</button>
                    </form>
                @endif
            </article>
        @empty
            <p>{{ $buscar === '' ? 'No hay técnicos registrados en cuadrillas.' : 'No hay técnicos que coincidan con la búsqueda.' }}</p>
        @endforelse
    </div>
    {{ $tecnicos->links() }}
@endsection

@push('scripts')
    <script>
        document.querySelectorAll('[data-toggle-shift]').forEach((button) => {
            const form = button.closest('article')?.querySelector('[data-shift-form]');
            const cancel = form?.querySelector('[data-cancel-shift]');
            const setOpen = (open) => {
                form.hidden = !open;
                button.setAttribute('aria-expanded', String(open));
            };
            button.addEventListener('click', () => setOpen(form.hidden));
            cancel?.addEventListener('click', () => setOpen(false));
        });
    </script>
@endpush
