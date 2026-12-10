<a href="{{ route('almacen.index') }}" @if (request()->routeIs('almacen.index')) aria-current="page" @endif>
    @include('partials.inicio-icono', ['icono' => 'inventario'])
    Inventario
</a>
<a href="{{ route('almacen.movimientos') }}" @if (request()->routeIs('almacen.movimientos')) aria-current="page" @endif>
    @include('partials.inicio-icono', ['icono' => 'movimientos'])
    Historial de movimientos
</a>
<a href="{{ route('almacen.requisiciones') }}" @if (request()->routeIs('almacen.requisiciones')) aria-current="page" @endif>
    @include('partials.inicio-icono', ['icono' => 'requisiciones'])
    Requisiciones
</a>
