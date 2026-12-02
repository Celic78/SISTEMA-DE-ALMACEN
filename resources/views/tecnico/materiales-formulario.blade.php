<div class="material-request-fields">
    <div class="material-picker" data-material-picker>
        <label class="material-search-box" data-material-search-box hidden>
            <span>Buscar material</span>
            <span class="material-search-input">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                    <circle cx="10.5" cy="10.5" r="6.5" />
                    <path d="m15.5 15.5 4.5 4.5" />
                </svg>
                <input type="search" data-material-search autocomplete="off" placeholder="Ej. bisagra">
            </span>
        </label>
        <label>Material
            <select class="block w-full rounded border p-2" name="id_material" @required($materialObligatorio)>
                <option value="">Selecciona un material</option>
                @foreach ($materiales as $material)
                    <option value="{{ $material->getKey() }}" data-material-name="{{ $material->nombre_material }}">{{ $material->nombre_material }} · {{ number_format((float) $material->existencia->cantidad_disponible - (float) $material->existencia->cantidad_reservada, 2) }} {{ $material->unidad_medida }} disponibles</option>
                @endforeach
            </select>
        </label>
        <p class="material-search-status" data-material-search-status role="status"></p>
    </div>
    <label>Cantidad <input class="block rounded border p-2" name="cantidad" type="number" min=".01" step=".01" @required($materialObligatorio)></label>
    <label>Fecha y hora de recolección <input class="block rounded border p-2" name="recoleccion" type="datetime-local" @required($materialObligatorio)></label>
    <label class="material-request-note">Nota para Almacén (opcional) <input class="block rounded border p-2" name="nota" maxlength="500"></label>
</div>
