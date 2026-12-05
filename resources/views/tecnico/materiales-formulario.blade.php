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
    @endphp
    <div class="material-request-schedule" data-recoleccion data-reloj="{{ now($zona)->getTimestampMs() }}"
        data-zona="{{ $zona }}" data-apertura="{{ $apertura }}" data-cierre="{{ $cierre }}">
        <label>Fecha de recolección
            <select class="block rounded border p-2" name="fecha_recoleccion" @required($materialObligatorio)>
                <option value="">Selecciona una fecha</option>
            </select>
        </label>
        <label>Hora de recolección
            <select class="block rounded border p-2" name="hora_recoleccion" @required($materialObligatorio)>
                <option value="">Selecciona una fecha primero</option>
            </select>
        </label>
        <button type="button" class="button button-secondary" data-recoleccion-mas>Ver más fechas</button>
        <small>Lunes a viernes, de {{ $apertura }} a {{ $cierre }} (centro de México).</small>
    </div>
    <label class="material-request-note">Nota para Almacén (opcional) <input class="block rounded border p-2" name="nota" maxlength="500"></label>
</div>
