<nav aria-label="Módulos">
    <a href="{{ route('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif>
        @include('partials.inicio-icono', ['icono' => 'inicio'])
        Inicio
    </a>
    @if ($persona->email_tipo === 'almacen')
        @include('almacen.navegacion')
    @endif
    @foreach ($enlaces as $nombreRuta => $etiqueta)
        @php
            $filtrosPropios = match ($nombreRuta) {
                'cuadrillas.index' => ['proceso', 'terminadas'],
                default => [],
            };
            $icono = match ($nombreRuta) {
                'coordinacion.index' => 'incidencias',
                'coordinacion.reportes-incidencias' => 'estadisticas',
                'coordinacion.actividad' => 'actividad',
                'coordinacion.cuadrillas' => 'cuadrillas',
                'coordinacion.registros' => 'perfiles',
                'coordinacion.ubicaciones' => 'ubicaciones',
                'coordinacion.avisos.index' => 'calendario',
                'coordinacion.inventario' => 'inventario',
                'coordinacion.movimientos' => 'movimientos',
                'coordinacion.requisiciones' => 'requisiciones',
                'coordinacion.historial', 'reportes.estado' => 'historial',
                'cuadrillas.index' => 'ordenes',
                'reportes.create' => 'nuevo',
                default => 'reportes',
            };
        @endphp
        <a href="{{ route($nombreRuta) }}" @if (request()->routeIs($nombreRuta) && ! in_array(request('estado'), $filtrosPropios, true)) aria-current="page" @endif>
            @include('partials.inicio-icono', ['icono' => $icono])
            {{ $etiqueta }}
        </a>
    @endforeach
    @if ($persona->email_tipo === 'tecnico')
        <a href="{{ route('cuadrillas.index', ['estado' => 'proceso']) }}" @if (request()->routeIs('cuadrillas.index') && request('estado') === 'proceso') aria-current="page" @endif>
            @include('partials.inicio-icono', ['icono' => 'proceso'])
            Proceso de trabajo
        </a>
        <a href="{{ route('cuadrillas.index', ['estado' => 'terminadas']) }}" @if (request()->routeIs('cuadrillas.index') && request('estado') === 'terminadas') aria-current="page" @endif>
            @include('partials.inicio-icono', ['icono' => 'terminadas'])
            Trabajos terminados
        </a>
    @endif
</nav>
<div class="workspace-controls">
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button type="submit" class="button button-secondary">Cerrar sesión</button>
    </form>
</div>
