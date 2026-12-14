@extends('layouts.private')

@section('title', 'Actividad del sistema')

@section('content')
    <h1 class="mb-4 text-2xl font-bold">Actividad de todo el sistema</h1>
    <p class="mb-4">El registro automático de operaciones comienza al instalar esta actualización. También se mostrarán las acciones anteriores que ya estén guardadas en la bitácora.</p>
    @include('partials.alerts')
    <form method="GET" action="{{ route('coordinacion.actividad') }}" class="mb-4 flex flex-wrap items-end gap-3" role="search">
        <label>Buscar persona o acción
            <input type="search" name="buscar" value="{{ $buscar }}" maxlength="100" class="block rounded border p-2">
        </label>
        <label>Perfil
            <select name="perfil" class="block rounded border p-2">
                <option value="">Todos los perfiles</option>
                @foreach (['coordinador' => 'Coordinación', 'tecnico' => 'Técnicos', 'almacen' => 'Almacén', 'profesor' => 'Personal docente', 'personal' => 'Personal', 'alumno' => 'Alumnos históricos'] as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected($perfil === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
        </label>
        <label>Desde
            <input type="date" name="desde" value="{{ request('desde') }}" class="block rounded border p-2">
        </label>
        <label>Hasta
            <input type="date" name="hasta" value="{{ request('hasta') }}" class="block rounded border p-2">
        </label>
        <button class="button button-primary">Filtrar</button>
        <a class="button button-secondary" href="{{ route('coordinacion.actividad') }}">Limpiar</a>
    </form>

    <div class="warehouse-table-wrap rounded-xl border border-slate-200 bg-white" role="region" aria-label="Registro de actividad" tabindex="0">
        <table class="warehouse-table warehouse-movements-table">
            <thead><tr><th>Fecha y hora</th><th>Perfil</th><th>Persona</th><th>Acción</th><th>Detalles</th></tr></thead>
            <tbody>
                @forelse ($actividad as $registro)
                    @php($detalle = json_decode((string) $registro->descripcion, true))
                    @php
                        $accionesLegibles = [
                            'coordinacion.cuadrillas.actualizar' => 'Actualizó el turno de un técnico',
                            'REQUISICION_MATERIALES_ALMACEN' => 'Solicitó materiales al almacén',
                            'ENTREGA_REQUISICION' => 'Registró la entrega de una requisición',
                            'SOLICITUD_INSUMOS_TECNICO' => 'Un técnico solicitó materiales',
                            'AVANCE_ORDEN' => 'Actualizó el avance de una orden',
                            'INSTRUCCIONES_ASIGNACION' => 'Agregó instrucciones a una asignación',
                            'CAMBIO_ESTADO_ORDEN' => 'Actualizó el estado de una orden',
                        ];
                        $accionLegible = $accionesLegibles[$registro->accion] ?? ucfirst(str_replace(['.', '_', '/'], [' · ', ' ', ' '], $registro->accion));
                        $etiquetasCampos = [
                            'turno_tecnico' => 'Turno', 'estado' => 'Estado', 'id_orden' => 'Orden',
                            'id_solicitud' => 'Reporte', 'id_material' => 'Material', 'material_id' => 'Material',
                            'cantidad' => 'Cantidad', 'tipo' => 'Movimiento', 'comentarios' => 'Comentario',
                            'observaciones' => 'Observaciones', 'descripcion' => 'Descripción', 'nombre' => 'Nombre',
                            'fecha' => 'Fecha', 'fecha_recoleccion' => 'Fecha de recolección', 'hora_recoleccion' => 'Hora de recolección',
                        ];
                        $valoresLegibles = [
                            'matutino' => 'Matutino', 'vespertino' => 'Vespertino', 'en_proceso' => 'En proceso',
                            'en_espera' => 'En espera', 'en_pruebas' => 'En pruebas', 'asignada' => 'Asignada',
                            'resuelta' => 'Resuelta', 'aprobada' => 'Aprobada', 'rechazada' => 'Rechazada',
                            'entrada' => 'Entrada', 'salida' => 'Salida', 'pendiente' => 'Pendiente', 'recogida' => 'Recogida',
                        ];
                        $parametrosLegibles = is_array($detalle['parametros'] ?? null)
                            ? collect($detalle['parametros'])->reject(fn ($valor, $campo) => in_array($campo, ['_token', '_method', 'page', 'buscar'], true) || is_array($valor) || $valor === null || $valor === '')
                            : collect();
                    @endphp
                    <tr>
                        <td>{{ $registro->fecha?->copy()->setTimezone('America/Mexico_City')->format('d/m/Y H:i:s') }}</td>
                        <td>{{ $registro->usuario?->area ?: ucfirst((string) ($registro->usuario?->email_tipo ?? 'Cuenta eliminada')) }}</td>
                        <td>{{ $registro->usuario?->name ?? 'Cuenta eliminada' }}</td>
                        <td><strong>{{ $accionLegible }}</strong></td>
                        <td class="max-w-xl">
                            @if (is_array($detalle))
                                @if ($parametrosLegibles->isNotEmpty())
                                    <ul class="list-inside list-disc">
                                        @foreach ($parametrosLegibles as $campo => $valor)
                                            <li><strong>{{ $etiquetasCampos[$campo] ?? ucfirst(str_replace('_', ' ', $campo)) }}:</strong> {{ $valoresLegibles[mb_strtolower((string) $valor)] ?? $valor }}</li>
                                        @endforeach
                                    </ul>
                                @elseif (! empty($detalle['message']))
                                    {{ $detalle['message'] }}
                                @else
                                    <span>Se guardó el registro de esta acción.</span>
                                @endif
                            @else
                                {{ $registro->descripcion ?: 'Se guardó el registro de esta acción.' }}
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No hay actividad que coincida con los filtros.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $actividad->links() }}</div>
@endsection
