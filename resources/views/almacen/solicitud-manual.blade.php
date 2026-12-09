<details class="technical-order-material mt-3">
    <summary>{{ $etiqueta }}</summary>
    <form method="POST" action="{{ $destino }}" class="mt-2 grid gap-2">
        @csrf
        <label>Nombre del material <input class="block rounded border p-2" name="nombre_material" maxlength="120" required></label>
        <label>Cantidad <input class="block rounded border p-2" name="cantidad" type="number" min=".01" max="999999" step=".01" required></label>
        <label>Especificaciones o nota para Almacén <input class="block rounded border p-2" name="nota" maxlength="500"></label>
        @include('partials.agenda-recoleccion', ['recoleccionObligatoria' => true])
        <div><button class="button button-secondary" type="submit" data-envia-requisicion>Enviar solicitud a Almacén</button></div>
    </form>
</details>
