@php
    $zona = \App\Services\AlmacenService::ZONA_RECOLECCION;
    $apertura = \App\Services\AlmacenService::HORA_APERTURA_RECOLECCION;
    $cierre = \App\Services\AlmacenService::HORA_CIERRE_RECOLECCION;
    $ahora = now($zona);

@endphp
<div class="material-request-schedule" data-recoleccion data-reloj="{{ $ahora->getTimestampMs() }}"
    data-zona="{{ $zona }}" data-apertura="{{ $apertura }}" data-cierre="{{ $cierre }}"
    data-inhabiles="{{ json_encode(config('almacen.dias_inhabiles', [])) }}">
    <div>
        <input type="hidden" name="fecha_recoleccion" data-recoleccion-fecha-campo>
        <details class="report-calendar" data-recoleccion-calendario>
            <summary>Fecha de recolección · <span data-recoleccion-fecha>Selecciona un día</span></summary>
            <div class="recoleccion-navegacion">
                <button type="button" class="button button-secondary" data-recoleccion-mes="-1" aria-label="Mes anterior">‹</button>
                <strong data-recoleccion-titulo aria-live="polite"></strong>
                <button type="button" class="button button-secondary" data-recoleccion-mes="1" aria-label="Mes siguiente">›</button>
            </div>
            <div class="recoleccion-dias" data-recoleccion-dias role="group" aria-label="Días del mes"></div>
        </details>
        <p class="material-search-status" data-recoleccion-error role="status"></p>
    </div>
    <label>Hora de recolección
        <input class="block rounded border p-2" type="time" name="hora_recoleccion"
            min="{{ $apertura }}" max="{{ $cierre }}" @required($recoleccionObligatoria)>
    </label>
    <small>Lunes a viernes, de {{ $apertura }} a {{ $cierre }} (centro de México).</small>
</div>
