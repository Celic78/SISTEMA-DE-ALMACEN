@extends('layouts.private')

@section('title', 'Edificios y espacios')

@section('content')
    <h1 class="mb-4 text-2xl font-bold">Edificios y espacios</h1>
    @include('partials.alerts')
    <div class="grid gap-4">
        <section class="rounded-xl border border-slate-200 bg-white p-4">
            <h2 class="mb-3 font-bold">Agregar edificio</h2>
            <form class="flex flex-wrap items-end gap-3" method="POST" action="{{ route('coordinacion.ubicaciones.edificios') }}">
                @csrf
                <label class="grid gap-1">Nombre del edificio
                    <input class="rounded border p-2" name="nombre" value="{{ old('nombre') }}" maxlength="100" placeholder="Ej. Docencia 1" required>
                </label>
                <button class="button button-primary">Agregar edificio</button>
            </form>
        </section>
        @if ($edificiosActivos->isNotEmpty())
            <section class="rounded-xl border border-slate-200 bg-white p-4">
                <h2 class="mb-3 font-bold">Agregar nivel, área o espacio</h2>
                <form class="grid grid-cols-1 items-end gap-3 sm:grid-cols-2" method="POST" action="{{ route('coordinacion.ubicaciones.espacios') }}">
                    @csrf
                    <label class="grid min-w-0 gap-1">Edificio o área externa
                        <select class="w-full min-w-0 rounded border p-2" name="id_edificio" required>
                            <option value="">Selecciona un edificio o área externa</option>
                            @include('partials.opciones-ubicacion', ['ubicaciones' => $edificiosActivos, 'seleccion' => old('id_edificio')])
                        </select>
                    </label>
                    <label class="grid min-w-0 gap-1">Tipo de espacio
                        <select class="w-full min-w-0 rounded border p-2" name="tipo_espacio" required>
                            <option value="">Selecciona un tipo</option>
                            @foreach (['Planta', 'Zona', 'Área', 'Aula', 'Laboratorio', 'Baño', 'Oficina', 'Acceso', 'Otro'] as $tipo)
                                <option @selected(old('tipo_espacio') === $tipo)>{{ $tipo }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="grid min-w-0 gap-1">Pertenece a (opcional)
                        <select class="w-full min-w-0 rounded border p-2" name="id_espacio_padre">
                            <option value="">Nivel superior del edificio</option>
                            @foreach ($espacios as $opcionPadre)
                                @if ($edificiosActivos->contains('id_edificio', $opcionPadre->id_edificio))
                                    <option value="{{ $opcionPadre->getKey() }}" @selected((string) old('id_espacio_padre') === (string) $opcionPadre->getKey())>{{ $opcionPadre->ruta_completa }}</option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                    <label class="grid min-w-0 gap-1">Nombre o número
                        <input class="w-full min-w-0 rounded border p-2" name="nombre_espacio" value="{{ old('nombre_espacio') }}" maxlength="100" placeholder="Ej. Aula 21" required>
                    </label>
                    <label class="grid min-w-0 gap-1">Piso (opcional)
                        <input class="w-full min-w-0 rounded border p-2" name="piso" value="{{ old('piso') }}" maxlength="100">
                    </label>
                    <button class="button button-primary">Agregar espacio</button>
                </form>
            </section>
        @endif
        @foreach ($edificios->sortBy('es_area_externa') as $edificio)
            @if ($loop->first || $edificio->es_area_externa !== $externaAnterior)
                <h2 class="font-bold">{{ $edificio->es_area_externa ? 'Áreas externas' : 'Edificios' }}</h2>
            @endif
            @php($externaAnterior = $edificio->es_area_externa)
            <details class="rounded-xl border border-slate-200 bg-white p-4" data-edificio-espacios>
                <summary class="cursor-pointer font-bold">{{ $edificio->nombre }} · {{ $edificio->espacios_count }} {{ $edificio->espacios_count === 1 ? 'espacio' : 'registros de ubicación' }} @if ($edificio->baja_en) · Dado de baja @endif</summary>
                @unless ($edificio->baja_en)
                    @include('coordinacion.confirmar-baja', [
                        'accion' => $edificio->es_area_externa ? 'Dar de baja área externa' : 'Dar de baja edificio',
                        'destino' => route('coordinacion.ubicaciones.edificios.baja', $edificio),
                        'consecuencia' => 'Sus espacios dejarán de estar disponibles para nuevos reportes. Los reportes existentes seguirán disponibles.',
                        'nombre' => $edificio->nombre,
                    ])
                @endunless
                <label class="material-search-input mt-3 block max-w-xl">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="11" cy="11" r="7"></circle>
                        <path d="m20 20-4-4"></path>
                    </svg>
                    <span class="sr-only">Buscar espacios en {{ $edificio->nombre }}</span>
                    <input type="search" autocomplete="off" data-buscar-espacio placeholder="Buscar en {{ $edificio->nombre }}…" aria-label="Buscar espacios en {{ $edificio->nombre }}">
                </label>
                <ul class="mt-3 space-y-2">
                    @forelse ($espacios->where('id_edificio', $edificio->getKey())->sortBy('ruta_catalogo', SORT_NATURAL | SORT_FLAG_CASE) as $espacio)
                        <li data-espacio-buscable="{{ $espacio->ruta_catalogo }} {{ $espacio->tipo_espacio }} {{ $espacio->piso }}" class="border-l-2 border-slate-200 pl-3" style="margin-left: {{ min((int) $espacio->profundidad_catalogo, 4) * 1.25 }}rem">
                            <a class="font-medium underline underline-offset-2" href="{{ route('coordinacion.bienes.index', $espacio) }}" aria-label="Abrir inventario de {{ $espacio->ruta_catalogo }}">{{ $espacio->nombre_espacio }}</a>
                            <span class="text-slate-600">· {{ $espacio->tipo_espacio }} · {{ $espacio->piso }}</span>
                            <span class="text-slate-500">· {{ $espacio->bienes_count }} {{ $espacio->bienes_count === 1 ? 'mueble con código activo' : 'muebles con código activo' }}</span>
                            <a class="ml-2 underline" href="{{ route('coordinacion.bienes.index', $espacio) }}">Inventario</a>
                        </li>
                    @empty
                        <li>Agrega un espacio para habilitar reportes en este edificio.</li>
                    @endforelse
                </ul>
                <p class="mt-3 text-sm text-slate-500" data-sin-coincidencias hidden>No hay espacios que coincidan con la búsqueda.</p>
            </details>
        @endforeach
    </div>
@endsection

@push('scripts')
    <script>
        (() => {
            const normalizar = (texto) => texto
                .normalize('NFD')
                .replace(/[\u0300-\u036f]/g, '')
                .toLocaleLowerCase('es');

            document.querySelectorAll('[data-edificio-espacios]').forEach((edificio) => {
                const buscador = edificio.querySelector('[data-buscar-espacio]');
                const espacios = [...edificio.querySelectorAll('[data-espacio-buscable]')];
                const sinCoincidencias = edificio.querySelector('[data-sin-coincidencias]');

                buscador?.addEventListener('input', () => {
                    const consulta = normalizar(buscador.value.trim());
                    let visibles = 0;

                    espacios.forEach((espacio) => {
                        const coincide = normalizar(espacio.dataset.espacioBuscable || '').includes(consulta);
                        espacio.hidden = !coincide;
                        visibles += coincide ? 1 : 0;
                    });

                    if (sinCoincidencias) {
                        sinCoincidencias.hidden = consulta === '' || visibles > 0;
                    }
                });
            });
        })();
    </script>
@endpush
