<span class="workspace-avatar" aria-hidden="true">
    @if ($usuario->foto_perfil)
        <img src="{{ route('perfil.foto') }}" alt="" width="72" height="72">
    @else
        <svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" focusable="false">
            @if ($usuario->email_tipo === 'tecnico')
                <path d="M12 22v-2a12 12 0 0 1 24 0v2M9 22h30M24 8v7M16 24a8 8 0 0 0 16 0M9 42a15 15 0 0 1 30 0"/>
                <path d="M17 34v8m14-8v8"/>
            @elseif ($usuario->email_tipo === 'coordinador' || $usuario->isAdmin())
                <circle cx="24" cy="15" r="8"/>
                <path d="M8 43v-4a12 12 0 0 1 10-12l6 5 6-5a12 12 0 0 1 10 12v4M18 27l-2 8 8 8 8-8-2-8m-6 5-2 6 2 3 2-3z"/>
            @elseif ($usuario->email_tipo === 'almacen')
                <circle cx="24" cy="12" r="7"/>
                <path d="M10 34v-2a14 14 0 0 1 28 0v2M14 31h20v12H14zM24 31v6"/>
            @elseif ($usuario->email_tipo === 'profesor')
                <circle cx="14" cy="14" r="6"/>
                <path d="M4 41v-7a10 10 0 0 1 20 0v7m-2-13 9-4M26 8h18v20H30m2-13h6m-6 5h8"/>
            @else
                <path d="m8 15 16-7 16 7-16 7zM14 18v6a10 10 0 0 0 20 0v-6M40 15v9M9 43a15 15 0 0 1 30 0"/>
            @endif
        </svg>
    @endif
</span>
