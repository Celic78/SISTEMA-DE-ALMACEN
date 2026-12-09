<div data-live-material aria-live="polite">
    @if ($estados = $estadosMaterial->get($orden->getKey()))
        <ul class="list-inside list-disc">
            @foreach ($estados as $estadoMaterial => $cantidad)
                <li>{{ $estadoMaterial }} @if ($cantidad > 1) · {{ $cantidad }} requisiciones @endif</li>
            @endforeach
        </ul>
    @endif
    @if ($movimiento = $orden->movimientosMaterial->sortByDesc('id_movimiento')->first())
        <p>Último movimiento de Almacén · {{ ucfirst($movimiento->tipo_movimiento) }} de {{ $movimiento->material?->nombre_material ?? 'material' }} · {{ $movimiento->fecha_movimiento?->format('d/m/Y H:i') }}</p>
    @endif
</div>
