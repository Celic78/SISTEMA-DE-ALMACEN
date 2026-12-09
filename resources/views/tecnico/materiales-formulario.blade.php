<div class="material-request-fields" data-material-request>
    <div class="material-request-list" data-material-list>
        @include('tecnico.materiales-fila', ['fila' => 0, 'extra' => false])
    </div>
    <template data-material-template>
        @include('tecnico.materiales-fila', ['fila' => '__fila__', 'extra' => true])
    </template>
    <button type="button" class="button button-secondary" data-material-add>Agregar otro artículo</button>
    @include('partials.agenda-recoleccion', ['recoleccionObligatoria' => $materialObligatorio])
    <label class="material-request-note">Nota para Almacén (opcional) <input class="block rounded border p-2" name="nota" maxlength="500"></label>
    <fieldset class="mt-3 rounded border border-dashed p-3">
        <legend class="font-semibold">Material no listado (opcional)</legend>
        <label>Descripción del material o herramienta
            <input class="block w-full rounded border p-2" name="material_especial" maxlength="255" placeholder="Describe lo que necesitas">
        </label>
        <label>Cantidad
            <input class="block rounded border p-2" name="cantidad_especial" type="number" min=".01" max="999999" step=".01">
        </label>
    </fieldset>
</div>
