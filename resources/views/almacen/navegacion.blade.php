<a href="{{ route('almacen.index') }}" @if (request()->routeIs('almacen.index')) aria-current="page" @endif>
    Inventario
</a>
<a href="{{ route('almacen.movimientos') }}" @if (request()->routeIs('almacen.movimientos')) aria-current="page" @endif>
    Historial de movimientos
</a>
<a href="{{ route('almacen.requisiciones') }}" @if (request()->routeIs('almacen.requisiciones')) aria-current="page" @endif>
    Requisiciones
</a>
