<div class="material-request-fields" data-material-request>
    <div class="material-request-list" data-material-list>
        @include('tecnico.materiales-fila', ['fila' => 0, 'extra' => false])
    </div>
    <template data-material-template>
        @include('tecnico.materiales-fila', ['fila' => '__fila__', 'extra' => true])
    </template>
    <button type="button" class="button button-secondary" data-material-add>Agregar otro artículo</button>
    @php
        $zona = \App\Services\AlmacenService::ZONA_RECOLECCION;
        $apertura = \App\Services\AlmacenService::HORA_APERTURA_RECOLECCION;
        $cierre = \App\Services\AlmacenService::HORA_CIERRE_RECOLECCION;
        $ahora = now($zona);
        $primerDia = $ahora->isWeekend() || $ahora->format('H:i') >= $cierre
            ? $ahora->copy()->nextWeekday()
            : $ahora;
    @endphp
    <div class="material-request-schedule" data-recoleccion data-reloj="{{ $ahora->getTimestampMs() }}"
        data-zona="{{ $zona }}" data-apertura="{{ $apertura }}" data-cierre="{{ $cierre }}">
        <label>Fecha de recolección
            <input class="block rounded border p-2" type="date" name="fecha_recoleccion"
                min="{{ $primerDia->toDateString() }}" @required($materialObligatorio)>
        </label>
        <label>Hora de recolección
            <input class="block rounded border p-2" type="time" name="hora_recoleccion"
                min="{{ $apertura }}" max="{{ $cierre }}" @required($materialObligatorio)>
        </label>
        <small>Lunes a viernes, de {{ $apertura }} a {{ $cierre }} (centro de México).</small>
    </div>
    <label class="material-request-note">Nota para Almacén (opcional) <input class="block rounded border p-2" name="nota" maxlength="500"></label>
</div>
