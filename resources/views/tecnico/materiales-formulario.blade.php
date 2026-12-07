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
</div>
