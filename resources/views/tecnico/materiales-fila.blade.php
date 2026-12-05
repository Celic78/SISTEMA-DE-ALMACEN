<div class="material-picker" data-material-picker>
    <div>
        <span>Artículo</span>
        <details class="material-dropdown" data-material-dropdown>
            <summary class="button button-secondary" data-material-label>Selecciona un artículo</summary>
            <div class="material-dropdown-panel">
                <label class="material-search-box">
                    <span class="sr-only">Buscar material o herramienta</span>
                    <span class="material-search-input">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                            <circle cx="10.5" cy="10.5" r="6.5" />
                            <path d="m15.5 15.5 4.5 4.5" />
                        </svg>
                        <input type="search" data-material-search autocomplete="off" placeholder="Buscar material o herramienta">
                    </span>
                </label>
                <p class="material-search-status" data-material-search-status role="status"></p>
                <div class="material-dropdown-options">
                    @foreach (['Materiales', 'Herramientas'] as $grupo)
                        @if ($materiales->has($grupo))
                            <div data-material-group>
                                <strong>{{ $grupo }}</strong>
                                @foreach ($materiales->get($grupo) as $material)
                                    <button type="button" data-material-option="{{ $material->getKey() }}">
                                        {{ $material->nombre_material }} · {{ $material->unidad_medida }}
                                    </button>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        </details>
        <select name="insumos[{{ $fila }}][id_material]" data-material-select hidden>
            <option value=""></option>
            @foreach ($materiales->flatten(1) as $material)
                <option value="{{ $material->getKey() }}">{{ $material->nombre_material }} · {{ $material->unidad_medida }}</option>
            @endforeach
        </select>
    </div>
    <label>Cantidad <input class="block rounded border p-2" name="insumos[{{ $fila }}][cantidad]" type="number" min=".01" max="999999" step=".01" @required($materialObligatorio)></label>
    @if ($extra)
        <button type="button" class="button button-secondary" data-material-remove>Quitar artículo</button>
    @endif
</div>
