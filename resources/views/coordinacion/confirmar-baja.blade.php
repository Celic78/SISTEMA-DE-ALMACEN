<details class="mt-2">
    <summary class="button button-secondary cursor-pointer">{{ $accion }}</summary>
    <form class="mt-2 grid gap-2" method="POST" action="{{ $destino }}">
        @csrf
        @method('DELETE')
        <p>{{ $consecuencia }}</p>
        <label class="flex items-center gap-2">
            <input type="checkbox" name="confirmar_baja" value="1" required>
            Confirmo la baja de {{ $nombre }}
        </label>
        <div><button class="button button-primary" type="submit">Confirmar baja</button></div>
    </form>
</details>
