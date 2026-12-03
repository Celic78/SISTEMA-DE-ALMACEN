<form method="GET" action="{{ route($rutaDirectorio) }}{{ $anclaDirectorio ?? '' }}" role="search" class="mb-4 flex flex-wrap items-end gap-3">
    @foreach ($parametrosDirectorio ?? [] as $campo => $valor)
        <input type="hidden" name="{{ $campo }}" value="{{ $valor }}">
    @endforeach
    <label class="material-search-box">
        <span>Buscar por nombre o correo</span>
        <span class="material-search-input">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" focusable="false">
                <circle cx="10.5" cy="10.5" r="6.5" />
                <path d="m15.5 15.5 4.5 4.5" />
            </svg>
            <input name="buscar" type="search" maxlength="100" value="{{ $buscar }}">
        </span>
    </label>
    <button class="button button-secondary" type="submit">Buscar</button>
    @if ($buscar !== '')
        <a class="button button-secondary" href="{{ route($rutaDirectorio, $parametrosDirectorio ?? []) }}{{ $anclaDirectorio ?? '' }}">Limpiar</a>
    @endif
</form>
