@extends('layouts.private')

@section('title', 'Historial de movimientos')

@section('content')
    <header class="module-heading">
        <span class="module-heading-icon">
            @include('partials.inicio-icono', ['icono' => 'movimientos'])
        </span>
        <div class="module-heading-copy">
            <h1>{{ $requisicion > 0 ? 'Reporte de salida · Orden #'.$orden : 'Historial de movimientos' }}</h1>
        </div>
        @include('partials.ilustracion-modulo', ['figura' => 'movimientos', 'detalle' => 'inventario'])
    </header>
    @include('partials.alerts')
    @if ($requisicion > 0)
        <a class="button button-secondary mb-4" href="{{ route($esCoordinacion ? 'coordinacion.requisiciones' : 'almacen.requisiciones', ['orden' => $orden, 'desde' => request('desde')]) }}">← Volver a requisiciones</a>
    @endif
    @unless ($requisicion > 0)
    @php($rutaMovimientos = $esCoordinacion ? 'coordinacion.movimientos' : 'almacen.movimientos')
    <section class="mb-4" aria-labelledby="reportes-movimientos">
        <h2 id="reportes-movimientos" class="mb-2 text-xl font-bold">Reportes automáticos</h2>
        <form id="filtro-periodo-almacen" method="GET" action="{{ route($rutaMovimientos) }}" class="flex flex-wrap items-end gap-2">
            <label>Periodo
                <select name="periodo" class="block rounded border p-2">
                    @foreach (['todos' => 'Todo el historial', 'dia' => 'Día', 'semana' => 'Semana (lunes a sábado)', 'mes' => 'Mes', 'anio' => 'Año'] as $clave => $etiqueta)
                        <option value="{{ $clave }}" @selected($periodo === $clave)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
            </label>
            <label data-periodos="dia" @if ($periodo !== 'dia') hidden @endif>Fecha de referencia
                <input type="date" name="fecha" value="{{ $fecha->toDateString() }}" class="block rounded border p-2">
            </label>
            <label data-periodos="semana" @if ($periodo !== 'semana') hidden @endif>Semana
                <select name="semana" class="block rounded border p-2">
                    @for ($lunes = $ultimoLunes->copy(); $lunes >= $primerLunes; $lunes->subWeek())
                        @php($sabado = $lunes->copy()->addDays(5))
                        <option value="{{ $lunes->toDateString() }}" @selected($lunes->isSameDay($lunesSeleccionado))>
                            {{ $lunes->format('Y-m') === $sabado->format('Y-m') ? $lunes->day : $lunes->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}
                            al {{ $sabado->locale('es')->isoFormat('D [de] MMMM [de] YYYY') }}
                        </option>
                    @endfor
                </select>
            </label>
            <label data-periodos="mes" @if ($periodo !== 'mes') hidden @endif>Mes
                <select name="mes" class="block rounded border p-2">
                    @foreach (range(1, 12) as $mes)
                        <option value="{{ $mes }}" @selected($fecha->month === $mes)>{{ $hoy->copy()->startOfYear()->setMonth($mes)->locale('es')->isoFormat('MMMM') }}</option>
                    @endforeach
                </select>
            </label>
            <label data-periodos="mes anio" @if (! in_array($periodo, ['mes', 'anio'], true)) hidden @endif>Año
                <input type="number" name="anio" min="1" max="9999" value="{{ $fecha->year }}" class="block rounded border p-2">
            </label>
            <button class="button button-primary">Ver reporte</button>
            @if ($periodo !== 'todos')
                <a class="button button-secondary" href="{{ route($rutaMovimientos, ['periodo' => 'dia']) }}">Ver movimientos de hoy</a>
            @endif
        </form>
        @if ($periodo !== 'todos' && ! $fechaDesde && ! $fechaHasta)
            <p class="mt-2">{{ $inicio->format('d/m/Y') }} al {{ $fin->format('d/m/Y') }} · {{ $movimientos->total() }} movimientos</p>
        @endif
        @if ($periodo === 'mes')
            <details class="mt-2">
                <summary>Reportes semanales del mes</summary>
                <ul>
                    @for ($lunes = $inicio->copy()->startOfWeek(1); $lunes <= $fin; $lunes->addWeek())
                        @php($sabado = $lunes->copy()->addDays(5))
                        @if ($sabado >= $inicio)
                            <li><a class="underline" href="{{ route($rutaMovimientos, ['periodo' => 'semana', 'fecha' => $lunes->toDateString()]) }}">{{ $lunes->format('d/m/Y') }} al {{ $sabado->format('d/m/Y') }}</a></li>
                        @endif
                    @endfor
                </ul>
            </details>
        @endif
    </section>
    <script>
        const filtroPeriodoAlmacen = document.getElementById('filtro-periodo-almacen');
        const periodoAlmacen = filtroPeriodoAlmacen.elements.periodo;
        const actualizarCamposPeriodo = () => {
            filtroPeriodoAlmacen.querySelectorAll('[data-periodos]').forEach((campo) => {
                campo.hidden = !campo.dataset.periodos.split(' ').includes(periodoAlmacen.value);
                campo.querySelector('input, select').disabled = campo.hidden;
            });
        };
        periodoAlmacen.addEventListener('change', actualizarCamposPeriodo);
        actualizarCamposPeriodo();
    </script>
    @endunless
    <div class="mb-4 flex flex-wrap gap-2">
        @if ($esCoordinacion)
            <a class="button button-primary" href="{{ route('coordinacion.inventario') }}">Inventario de materiales</a>
        @else
            <a class="button button-secondary" href="{{ route('almacen.index') }}">Registrar entrada en inventario</a>
            <a class="button button-secondary" href="{{ route('almacen.requisiciones') }}">Despachar requisiciones</a>
        @endif
    </div>
    <form method="GET" action="{{ route($esCoordinacion ? 'coordinacion.movimientos' : 'almacen.movimientos') }}" role="search" class="mb-4 flex flex-wrap items-end gap-2">
        <input type="hidden" name="periodo" value="{{ $periodo }}">
        <input type="hidden" name="fecha" value="{{ $fecha->toDateString() }}">
        @if ($requisicion > 0)
            <input type="hidden" name="requisicion" value="{{ $requisicion }}">
        @endif
        @if ($orden > 0)
            <input type="hidden" name="orden" value="{{ $orden }}">
        @endif
        @include('almacen.buscar-material', ['textoBusqueda' => $buscar])
        <label>Desde
            <input type="date" name="fecha_desde" value="{{ $fechaDesde }}" class="block rounded border p-2">
        </label>
        <label>Hasta
            <input type="date" name="fecha_hasta" value="{{ $fechaHasta }}" class="block rounded border p-2">
        </label>
        <label>Tipo de movimiento
            <select name="tipo" class="block rounded border p-2">
                <option value="todos" @selected(! in_array($tipo, ['entrada', 'salida', 'prestamos'], true))>Todos</option>
                <option value="entrada" @selected($tipo === 'entrada')>Entradas</option>
                <option value="salida" @selected($tipo === 'salida')>Salidas</option>
                <option value="prestamos" @selected($tipo === 'prestamos')>Préstamos</option>
            </select>
        </label>
        <button class="button button-secondary">Filtrar</button>
    </form>
    <div class="mb-4 flex flex-wrap gap-2">
        @php($parametrosExportacion = request()->except(['page', 'formato']))
        <a class="button button-secondary" href="{{ route($rutaMovimientos, $parametrosExportacion + ['formato' => 'excel']) }}">Descargar Excel editable (.csv)</a>
        <a class="button button-secondary" href="{{ route($rutaMovimientos, $parametrosExportacion + ['formato' => 'pdf']) }}" target="_blank" rel="noopener">Ver / guardar PDF</a>
    </div>
    <h2 class="mb-3 text-xl font-bold">{{ match ($tipo) {
        'salida' => 'Salida',
        'entrada' => 'Entrada',
        'prestamos' => 'Préstamos',
        default => 'Todos los movimientos',
    } }}</h2>
    <div class="warehouse-table-wrap rounded-xl border border-slate-200 bg-white" role="region" aria-label="Historial de movimientos" tabindex="0">
        <table class="warehouse-table warehouse-movements-table">
            <thead>
                <tr>
                    <th scope="col">Fecha</th>
                    <th scope="col">Material</th>
                    <th scope="col">Tipo</th>
                    <th scope="col">Cantidad</th>
                    <th scope="col">Motivo</th>
                    <th scope="col">Encargado a</th>
                    <th scope="col">Registró</th>
                    <th scope="col">Devolución</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($movimientos as $movimiento)
                    <tr>
                        @php($fechaMovimiento = $movimiento->fecha_movimiento?->copy()->setTimezone('America/Mexico_City'))
                        <td>
                            @if ($periodo === 'mes' && $fechaMovimiento?->isMonday())
                                <mark class="rounded px-1" style="background-color: #d4e9d8; color: #19382c;">{{ $fechaMovimiento->format('d/m/Y H:i') }}</mark>
                            @else
                                {{ $fechaMovimiento?->format('d/m/Y H:i') }}
                            @endif
                        </td>
                        <td>
                            {{ $movimiento->material?->nombre_material }}
                            @if ($movimiento->id_orden)
                                <small class="block">Movimiento #{{ $movimiento->getKey() }} · Orden #{{ $movimiento->id_orden }}</small>
                            @endif
                        </td>
                        <td>{{ match ($movimiento->clase_salida) {
                            'reposicion' => 'Reposición',
                            'prestamo' => 'Préstamo',
                            default => ucfirst($movimiento->tipo_movimiento),
                        } }}</td>
                        <td>{{ rtrim(rtrim($movimiento->cantidad, '0'), '.') }}</td>
                        <td>{{ $movimiento->motivo ?? '—' }}</td>
                        <td>{{ $movimiento->prestado_a ?? '—' }}</td>
                        <td>{{ $movimiento->usuarioAlmacen?->name }}</td>
                        <td>
                            @if ($movimiento->devuelto_en)
                                <p><strong>Sí devolvió</strong></p>
                                <small>{{ $movimiento->devuelto_en->format('d/m/Y H:i') }}</small>
                                @if ($movimiento->no_devuelto_en)
                                    <small>Marcado como no devuelto el {{ $movimiento->no_devuelto_en->format('d/m/Y H:i') }}</small>
                                @endif
                            @elseif ($movimiento->clase_salida === 'prestamo')
                                @if ($movimiento->no_devuelto_en)
                                    <p><strong>No devolvió</strong></p>
                                    <small>{{ $movimiento->no_devuelto_en->format('d/m/Y H:i') }}</small>
                                @else
                                    <p>Pendiente de devolución</p>
                                @endif
                                @unless ($esCoordinacion)
                                    <details class="warehouse-return-menu">
                                        <summary>Registrar devolución</summary>
                                        <form method="POST" action="{{ route('almacen.movimientos.devolver', $movimiento) }}">
                                            @csrf
                                            <button class="button button-secondary" type="submit">Sí devolvió</button>
                                            <button class="button button-secondary" type="submit"
                                                formaction="{{ route('almacen.movimientos.no-devuelto', $movimiento) }}"
                                                @disabled($movimiento->no_devuelto_en)>No devolvió</button>
                                        </form>
                                    </details>
                                @endunless
                            @else
                                —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td class="module-empty" colspan="8">@include('partials.estado-vacio-icono', ['figura' => 'movimientos']) No hay movimientos registrados para este filtro.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $movimientos->links() }}</div>
@endsection
