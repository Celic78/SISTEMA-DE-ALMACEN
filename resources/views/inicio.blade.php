@extends('layouts.private')

@section('title', 'Inicio')

@section('content')
    @php
        $iconosAccesos = [
            'coordinacion.inventario' => 'inventario',
            'coordinacion.cuadrillas' => 'cuadrillas',
            'coordinacion.index' => 'incidencias',
            'coordinacion.reportes-incidencias' => 'estadisticas',
            'coordinacion.actividad' => 'actividad',
            'coordinacion.registros' => 'perfiles',
            'coordinacion.ubicaciones' => 'ubicaciones',
            'coordinacion.avisos.index' => 'calendario',
            'coordinacion.movimientos' => 'movimientos',
            'coordinacion.requisiciones' => 'requisiciones',
            'coordinacion.historial' => 'historial',
            'cuadrillas.index' => 'ordenes',
            'cuadrillas.proceso' => 'proceso',
            'cuadrillas.terminadas' => 'terminadas',
            'almacen.index' => 'inventario',
            'almacen.requisiciones' => 'requisiciones',
            'almacen.movimientos' => 'movimientos',
            'reportes.create' => 'nuevo',
            'reportes.index' => 'reportes',
            'perfil.show' => 'perfil',
        ];
        $iconosIndicadores = match (auth()->user()->email_tipo) {
            'coordinador' => ['incidencias', 'proceso', 'calendario'],
            'tecnico' => ['ordenes', 'proceso', 'terminadas'],
            'almacen' => ['inventario', 'incidencias', 'requisiciones'],
            default => ['reportes', 'pendientes', 'terminadas'],
        };
    @endphp

    <div class="grid gap-5 sm:gap-7">
        <header class="module-heading module-heading-home">
            <span class="module-heading-icon">
                @include('partials.inicio-icono', ['icono' => 'inicio', 'clase' => 'size-7'])
            </span>
            <div class="module-heading-copy">
                <h1 class="text-3xl font-bold tracking-tight text-(--beige) sm:text-4xl">Inicio</h1>
                <p class="mt-1 text-(--ash-grey)">{{ $subtitulo }}</p>
            </div>
            @include('partials.ilustracion-modulo', ['figura' => 'proceso', 'detalle' => 'requisiciones'])
        </header>

        @include('partials.alerts')

        <section class="grid gap-3 sm:grid-cols-3" aria-label="Indicadores">
            @foreach ($indicadores as [$etiqueta, $cantidad, $url])
                <a href="{{ $url }}" class="home-tinted-card group flex min-w-0 items-center gap-3 rounded-2xl border border-(--line) p-4 transition-colors hover:border-(--accent) sm:flex-wrap xl:flex-nowrap">
                    <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-(--active) text-(--active-text)">
                        @include('partials.inicio-icono', ['icono' => $iconosIndicadores[$loop->index]])
                    </span>
                    <span class="grid min-w-0 gap-1">
                        <strong class="text-3xl leading-none font-bold tabular-nums">{{ number_format($cantidad) }}</strong>
                        <span class="text-sm leading-snug text-(--muted) group-hover:underline">{{ $etiqueta }}</span>
                    </span>
                </a>
            @endforeach
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ([($actividadTitulo ?? 'Actividad reciente') => $actividad, $pendientesTitulo => $pendientes] as $titulo => $filas)
                @php($esActividad = $loop->first)
                <section class="module-panel min-w-0">
                    <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-xl font-bold">
                            @include('partials.inicio-icono', ['icono' => $loop->first ? 'actividad' : 'pendientes', 'clase' => 'size-5 shrink-0 text-(--muted)'])
                            {{ $titulo }}
                        </h2>
                        @if ($loop->first && isset($actividadUrl))
                            <a class="button button-secondary home-panel-action" href="{{ $actividadUrl }}">Ver incidencias</a>
                        @elseif ($loop->last && isset($actividadUrl))
                            <a class="button button-secondary home-panel-action" href="{{ route('coordinacion.avisos.index') }}">Ver calendario</a>
                        @endif
                    </div>
                    <ul class="grid gap-3">
                        @forelse ($filas as [$texto, $fecha, $url])
                            <li class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 border-t border-(--line) pt-3">
                                <a class="min-w-0 wrap-break-word hover:underline" href="{{ $url }}">{{ $texto }}</a>
                                @if ($fecha)
                                    <time class="text-sm text-slate-600" datetime="{{ $fecha->toAtomString() }}">{{ $fecha->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</time>
                                @endif
                            </li>
                        @empty
                            <li class="module-empty">
                                @include('partials.estado-vacio-icono', ['figura' => $esActividad ? 'reportes' : 'calendario'])
                                @if (isset($actividadUrl))
                                    {{ $esActividad ? 'No hay incidencias registradas hoy.' : 'Sin mantenimientos próximos.' }}
                                @else
                                    Sin elementos para mostrar.
                                @endif
                            </li>
                        @endforelse
                    </ul>
                </section>
            @endforeach
        </div>

        <section aria-labelledby="inicio-accesos">
            <h2 id="inicio-accesos" class="mb-3 flex items-center gap-2 text-xl font-bold">
                @include('partials.inicio-icono', ['icono' => 'atajos', 'clase' => 'size-5 shrink-0 text-(--muted)'])
                Accesos rápidos
            </h2>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                @forelse ($seleccion as $clave)
                    @php([$etiqueta, $ruta] = $accesos[$clave])
                    <a href="{{ route($ruta, $accesos[$clave][2] ?? []) }}" class="home-tinted-card group flex min-w-0 items-center gap-3 rounded-2xl border border-(--line) p-3 font-semibold transition-colors hover:border-(--accent) sm:p-4">
                        <span class="grid size-11 shrink-0 place-items-center rounded-xl bg-(--active) text-(--active-text)">
                            @include('partials.inicio-icono', ['icono' => $iconosAccesos[$clave]])
                        </span>
                        <span class="min-w-0 flex-1 leading-snug group-hover:underline">{{ $etiqueta }}</span>
                        @include('partials.inicio-icono', ['icono' => 'flecha', 'clase' => 'size-5 shrink-0 text-(--muted)'])
                    </a>
                @empty
                    <p class="text-sm text-slate-600">Todavía no tienes accesos rápidos.</p>
                @endforelse
            </div>

            <details class="mt-4 rounded-2xl border border-(--line) bg-(--surface) p-4" @if ($errors->any()) open @endif>
                <summary class="cursor-pointer font-semibold">
                    @include('partials.inicio-icono', ['icono' => 'ajustes', 'clase' => 'mr-1 inline-block size-5 align-text-bottom text-(--muted)'])
                    Personalizar accesos rápidos
                </summary>
                <p class="mt-2 text-sm text-slate-600">Elige un apartado por posición. Selecciona «Sin acceso» para quitarlo.</p>
                <form method="POST" action="{{ route('inicio.accesos.update') }}" class="mt-4 grid gap-4">
                    @csrf
                    @method('PUT')
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        @for ($posicion = 0; $posicion < count($accesos); $posicion++)
                            <label class="grid gap-1 text-sm">
                                Posición {{ $posicion + 1 }}
                                <select name="accesos[]" class="w-full rounded-lg p-2">
                                    <option value="">Sin acceso</option>
                                    @foreach ($accesos as $clave => [$etiqueta])
                                        <option value="{{ $clave }}" @selected(old('accesos.'.$posicion, $seleccion[$posicion] ?? null) === $clave)>{{ $etiqueta }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @endfor
                    </div>
                    <button type="submit" class="button button-primary justify-self-start">Guardar accesos</button>
                </form>
            </details>
        </section>
    </div>
@endsection
