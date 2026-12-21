@extends('layouts.private')

@section('title', 'Reportes y Requisiciones')

@section('content')
    <h1 class="mb-4 text-2xl font-bold">Requisiciones de materiales @if ($orden > 0) · Orden #{{ $orden }} @endif</h1>
    @include('partials.alerts')
    @if ($esCoordinacion)
        @php
            $desde = request('desde');
            $estadoRegreso = in_array($desde, ['pendientes', 'asignadas', 'proceso', 'terminadas', 'duplicados', 'autorizaciones', 'desactivados'], true) ? $desde : 'pendientes';
        @endphp
        <a class="button button-secondary sticky-back mb-4" href="{{ route('coordinacion.index', ['estado' => $estadoRegreso]) }}{{ $orden > 0 ? '#orden-'.$orden : '' }}">← Volver a incidencias</a>
        <p class="mb-4">Consulta el material solicitado y su estado. Almacén aprueba y registra la recolección.</p>
    @else
        <a class="button button-secondary sticky-back mb-4" href="{{ route('almacen.movimientos') }}">← Volver a entradas y salidas</a>
    @endif
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Estado de las requisiciones">
        @foreach (['pendientes' => 'Pendientes', 'recogidas' => 'Recogidas', 'otras' => 'No recogidas y canceladas'] + ($esCoordinacion ? ['todas' => 'Todas'] : []) as $filtro => $etiqueta)
            <a class="button button-secondary" href="{{ route($esCoordinacion ? 'coordinacion.requisiciones' : 'almacen.requisiciones', ['vista' => $filtro] + request()->only('orden', 'desde')) }}" @if ($vista === $filtro) aria-current="page" @endif>{{ $etiqueta }}</a>
        @endforeach
    </nav>
    <div class="grid gap-4" data-live-panel>
        @forelse ($requisiciones as $requisicion)
            <article class="rounded-xl border border-slate-200 bg-white p-4" data-live-key="requisicion-{{ $requisicion['id_requisicion'] }}">
                <h2 class="font-bold">{{ $requisicion['folio_orden'] }} · {{ $requisicion['usuario_solicitante'] }}</h2>
                <p>{{ $requisicion['fecha_solicitud'] }} · {{ \App\Models\BitacoraSistema::ESTADOS_REQUISICION[$requisicion['estado']] ?? $requisicion['estado'] }}</p>
                @if ($requisicion['tecnico_responsable'] && $requisicion['tecnico_responsable'] !== $requisicion['usuario_solicitante'])
                    <p>Responsable actual: {{ $requisicion['tecnico_responsable'] }}</p>
                @endif
                <ul class="list-inside list-disc">
                    @foreach ($requisicion['insumos'] as $insumo)
                        <li>{{ $insumo['nombre'] ?? $insumo['nombre_solicitado'] ?? $insumo['nombre_material'] ?? $insumo['id_material'] ?? '' }} · {{ $insumo['cantidad'] ?? $insumo['cantidad_solicitada'] ?? '' }}</li>
                    @endforeach
                </ul>
                @if ($requisicion['recoleccion'])
                    <p>Recolección: {{ \Illuminate\Support\Carbon::parse($requisicion['recoleccion'])->format('d/m/Y H:i') }}</p>
                @endif
                @if ($requisicion['instrucciones'])<p>{{ $requisicion['instrucciones'] }}</p>@endif
                @if ($requisicion['motivo_cancelacion'])
                    <p>Motivo de cancelación: {{ $requisicion['motivo_cancelacion'] }}</p>
                @endif
                @if ($requisicion['movimientos_salida'])
                    <a class="underline" href="{{ route($esCoordinacion ? 'coordinacion.movimientos' : 'almacen.movimientos', ['tipo' => 'salida', 'requisicion' => $requisicion['id_requisicion'], 'desde' => $esCoordinacion ? $estadoRegreso : null]) }}">
                        Ver reporte de salida · #{{ implode(', #', array_map(fn ($id) => (string) $id, $requisicion['movimientos_salida'])) }}
                    </a>
                @endif
                @if ($requisicion['entrega'])
                    <p>Entrega: {{ $requisicion['fecha_entrega'] }} · {{ $requisicion['entrega'] }}</p>
                @elseif (! $esCoordinacion && $requisicion['tipo'] === 'REQUISICION_MATERIALES_ALMACEN' && $requisicion['estado'] === 'pendiente')
                    <form method="POST" action="{{ route('almacen.requisiciones.despacho', $requisicion['id_requisicion']) }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf
                        @if ($requisicion['fuera_catalogo'])
                            <label>Vincular material del inventario
                                <select class="block rounded border p-2" name="id_material" required>
                                    <option value="">Selecciona un material</option>
                                    @foreach ($materialesCatalogo as $material)
                                        <option value="{{ $material->getKey() }}">{{ $material->nombre_material }} · {{ $material->unidad_medida }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <p>Si aún no existe, agrégalo al inventario y registra sus existencias antes de aprobar.</p>
                        @endif
                        <button class="button button-primary" type="submit">Aprobar y registrar salida</button>
                    </form>
                    <form method="POST" action="{{ route('almacen.requisiciones.cancelar', $requisicion['id_requisicion']) }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf
                        <label>Motivo de cancelación <input name="motivo" maxlength="500" class="block rounded border p-2" required></label>
                        <button class="button button-secondary">Cancelar requisición</button>
                    </form>
                @endif
                @if (! $esCoordinacion && $requisicion['estado'] === 'aprobada')
                    <form method="POST" action="{{ route('almacen.requisiciones.recoleccion', $requisicion['id_requisicion']) }}" class="mt-3 flex flex-wrap gap-2">
                        @csrf
                        <button class="button button-primary" name="recoleccion" value="recogido">Material recogido</button>
                        @if (\App\Models\BitacoraSistema::vencioRecoleccion($requisicion['recoleccion']))
                            <button class="button button-secondary" name="recoleccion" value="no_recogido">Material no recogido</button>
                        @else
                            <p>Solo se puede registrar una inasistencia después de la cita.</p>
                        @endif
                    </form>
                    <details class="mt-3">
                        <summary>Cancelar despacho y reintegrar material</summary>
                        <form method="POST" action="{{ route('almacen.requisiciones.recoleccion', $requisicion['id_requisicion']) }}">
                            @csrf
                            <label>Motivo de cancelación <input name="motivo" maxlength="500" required class="block rounded border p-2"></label>
                            <button class="button button-secondary" name="recoleccion" value="cancelar">Confirmar cancelación y reintegro</button>
                        </form>
                    </details>
                @endif
                @if ($requisicion['devolucion'])
                    <p>Devolución: {{ $requisicion['fecha_devolucion'] }} · {{ $requisicion['cantidad_devuelta'] }} · {{ $requisicion['devolucion'] }}</p>
                @elseif (! $esCoordinacion && in_array($requisicion['estado'], ['entregada', 'recogida'], true) && count($requisicion['insumos']) === 1)
                    <form method="POST" action="{{ route('almacen.requisiciones.devolucion', $requisicion['id_requisicion']) }}" class="mt-3 flex flex-wrap items-end gap-2">
                        @csrf
                        <label>Cantidad devuelta <input class="block rounded border p-2" name="cantidad" type="number" min="0" step=".01" max="{{ $requisicion['insumos'][0]['cantidad'] }}" required></label>
                        <label>Condición y justificación del consumo <input class="block rounded border p-2" name="motivo" maxlength="500" required></label>
                        <button class="button button-secondary">Registrar devolución o consumo</button>
                    </form>
                @endif
            </article>
        @empty
            <p data-live-key="empty">No hay requisiciones en esta sección.</p>
        @endforelse
    </div>
    {{ $paginasRequisiciones->links() }}
@endsection
