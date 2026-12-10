@extends('layouts.private')

@section('title', $categoria['etiqueta'] ?? 'Inventario')

@section('content')
    <header class="module-heading">
        <span class="module-heading-icon">
            @include('partials.inicio-icono', ['icono' => 'inventario'])
        </span>
        <div class="module-heading-copy">
            <h1>{{ $categoria['etiqueta'] ?? 'Inventario de materiales' }}</h1>
        </div>
        @include('partials.ilustracion-modulo', ['figura' => 'inventario', 'detalle' => 'requisiciones'])
    </header>
    @include('partials.alerts')
    @php
        $rutaInventario = $esCoordinacion ? 'coordinacion.inventario' : 'almacen.index';
        $prefijoMaterial = $esCoordinacion ? 'coordinacion.material.' : 'almacen.material.';
    @endphp
    @if ($esCoordinacion)
        <a class="button button-secondary mb-4" href="{{ route('coordinacion.movimientos') }}">Ver entradas y salidas</a>
    @endif
    @unless ($esCoordinacion)
        <nav class="mb-4 flex flex-wrap gap-2" aria-label="Categorías de inventario">
            <a class="button button-secondary" href="{{ route($rutaInventario) }}" @if (! $categoria) aria-current="page" @endif>Todos los artículos</a>
            @foreach (\App\Models\SeccionAlmacen::CATEGORIAS as $clave => $categoriaInventario)
                <a class="button button-secondary" href="{{ route($rutaInventario, ['categoria' => $clave]) }}" @if (request('categoria') === $clave) aria-current="page" @endif>{{ $categoriaInventario['etiqueta'] }}</a>
            @endforeach
        </nav>
    @endunless
    <details class="mb-4 rounded-xl border border-slate-200 bg-white p-4" @if ($errors->hasAny(['nombre_material', 'id_seccion', 'unidad_medida'])) open @endif>
        <summary class="cursor-pointer font-bold">Agregar material</summary>
        <form method="POST" action="{{ route($prefijoMaterial.'store') }}" class="mt-3 flex flex-wrap items-end gap-2">
            @csrf
            <label>Nombre <input name="nombre_material" value="{{ old('nombre_material') }}" maxlength="255" class="block rounded border p-2" required></label>
            @if ($seccionActual)
                <input type="hidden" name="id_seccion" value="{{ $seccionActual->getKey() }}">
            @else
                <label>Categoría
                    <select name="id_seccion" class="block rounded border p-2" required>
                        @foreach ($secciones as $seccion)
                            <option value="{{ $seccion->getKey() }}" @selected(old('id_seccion') == $seccion->getKey())>{{ $seccion->nombre_seccion }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label>Unidad de medida <input name="unidad_medida" value="{{ old('unidad_medida') }}" maxlength="50" class="block rounded border p-2" required></label>
            <button class="button button-primary">Agregar</button>
        </form>
    </details>
    <form method="GET" action="{{ route($rutaInventario) }}" class="mb-5 flex flex-wrap items-end gap-2">
        @include('almacen.buscar-material', ['textoBusqueda' => $busqueda])
        @if ($categoria)
            <input type="hidden" name="categoria" value="{{ request('categoria') }}">
        @else
        <label>Categoría
            <select name="id_seccion" class="block rounded border p-2">
                <option value="">Todas</option>
                @foreach ($secciones as $seccion)
                    <option value="{{ $seccion->getKey() }}" @selected((string) request('id_seccion') === (string) $seccion->getKey())>{{ $seccion->nombre_seccion }}</option>
                @endforeach
            </select>
        </label>
        @endif
        <label>Stock
            <select name="stock" class="block rounded border p-2">
                <option value="">Cualquier existencia</option>
                <option value="disponible" @selected($stock === 'disponible')>Por encima del mínimo</option>
                <option value="bajo" @selected($stock === 'bajo')>En el mínimo o por debajo</option>
                <option value="agotado" @selected($stock === 'agotado')>Agotado</option>
            </select>
        </label>
        <button class="button button-secondary">Filtrar</button>
        <a class="button button-secondary" href="{{ route($rutaInventario, request()->only('categoria')) }}">Limpiar filtros</a>
    </form>
    <div class="warehouse-items">
        @forelse ($materiales as $material)
            @php($disponible = (float) ($material->existencia?->cantidad_disponible ?? 0))
            @php($reservado = (float) ($material->existencia?->cantidad_reservada ?? 0))
            @php($sePuedeEliminar = $disponible === 0.0 && $reservado === 0.0 && ! $material->movimientos_exists)
            <article class="warehouse-item rounded-xl border border-slate-200 bg-white">
                <div>
                    <h2 class="font-bold">{{ $material->nombre_material }}</h2>
                    <p>{{ $disponible }} {{ $material->unidad_medida }} @if ($reservado > 0) · {{ $reservado }} reservadas @endif</p>
                </div>
                <div class="warehouse-item-actions">
                    @php($parametros = ['material' => $material] + request()->only('categoria'))
                    <a class="button button-secondary" href="{{ route($prefijoMaterial.'operacion', $parametros + ['tipo' => 'entrada']) }}">{{ $esCoordinacion ? 'Registrar entrada' : 'Agregar' }}</a>
                    <a class="button button-secondary" href="{{ route($prefijoMaterial.'operacion', $parametros + ['tipo' => 'salida']) }}">{{ $esCoordinacion ? 'Registrar salida' : ($material->esHerramienta() ? 'Préstamos' : 'Reposición') }}</a>
                </div>
                @unless ($esCoordinacion)
                    <details class="warehouse-item-options">
                        <summary>Opciones</summary>
                        <form method="POST" action="{{ route('almacen.material.destroy', $material) }}">
                            @csrf
                            @method('DELETE')
                            <button class="button button-secondary" @disabled(! $sePuedeEliminar)>Eliminar material</button>
                            @unless ($sePuedeEliminar)
                                <small>Conserva existencias, reservas o movimientos registrados.</small>
                            @endunless
                        </form>
                    </details>
                @endunless
            </article>
        @empty
            <p class="module-empty">
                @include('partials.estado-vacio-icono', ['figura' => 'inventario'])
                No hay materiales para esta búsqueda.</p>
        @endforelse
    </div>
    {{ $materiales->links() }}
@endsection
