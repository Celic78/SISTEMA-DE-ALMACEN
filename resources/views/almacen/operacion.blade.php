@extends('layouts.private')

@section('title', $titulo)

@section('content')
    <header class="module-heading">
        <span class="module-heading-icon">
            @include('partials.inicio-icono', ['icono' => 'inventario'])
        </span>
        <div class="module-heading-copy">
            <h1>{{ $material->seccion?->nombre_seccion ?? 'Inventario' }}</h1>
        </div>
        @include('partials.ilustracion-modulo', ['figura' => 'inventario', 'detalle' => 'requisiciones'])
    </header>
    <section class="warehouse-operation rounded-xl border border-slate-200 bg-white" aria-labelledby="warehouse-operation-title">
        <a class="button button-secondary" href="{{ route($rutaInventario, $volver) }}">← Volver</a>
        <h2 id="warehouse-operation-title" class="text-xl font-bold">{{ $titulo }}</h2>
        <p>{{ $material->nombre_material }} · {{ $material->unidad_medida }}</p>
        @include('partials.alerts')
        <form method="POST" action="{{ route($rutaRegistro, $material) }}">
            @csrf
            <label>Motivo
                <input name="motivo" value="{{ old('motivo') }}" maxlength="250" required>
            </label>
            @if ($prestamo)
                <label>¿A quién se prestó?
                    <input name="prestado_a" value="{{ old('prestado_a') }}" maxlength="150" required>
                </label>
            @endif
            <label>Cantidad
                <input name="cantidad" value="{{ old('cantidad') }}" type="number" min=".01" max="999999" step=".01" required>
            </label>
            <button class="button button-primary" type="submit">Aceptar</button>
        </form>
    </section>
@endsection
