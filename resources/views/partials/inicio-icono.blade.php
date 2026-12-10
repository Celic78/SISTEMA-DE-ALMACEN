<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" class="{{ $clase ?? 'size-6' }}" aria-hidden="true" focusable="false" data-icono="{{ $icono }}">
    @switch($icono)
        @case('inventario')
            <path d="M4 7 12 3l8 4v10l-8 4-8-4V7Zm0 0 8 4 8-4m-8 4v10m-4-12 8-4"/>
            @break
        @case('cuadrillas')
            <path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m18 0v-2a4 4 0 0 0-3-3.9M14 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0Zm3-4a4 4 0 0 1 0 8"/>
            @break
        @case('incidencias')
            <path d="M10.3 4.3 3 17a1.8 1.8 0 0 0 1.6 2.7h14.8A1.8 1.8 0 0 0 21 17L13.7 4.3a2 2 0 0 0-3.4 0ZM12 9v4m0 3h.01"/>
            @break
        @case('estadisticas')
            <path d="M4 4v16h16M8 16v-3m4 3V8m4 8v-5m4 5V5"/>
            @break
        @case('actividad')
            <path d="M3 12h4l3-7 4 14 3-7h4"/>
            @break
        @case('perfiles')
            <path d="M4 4h16v16H4zM8 16v-1a2 2 0 0 1 4 0v1m-2-4a2 2 0 1 0 0-4 2 2 0 0 0 0 4Zm5-2h2m-2 4h2"/>
            @break
        @case('ubicaciones')
            <path d="M12 21s6-4.3 6-11a6 6 0 1 0-12 0c0 6.7 6 11 6 11Zm2-11a2 2 0 1 1-4 0 2 2 0 0 1 4 0Z"/>
            @break
        @case('calendario')
            <path d="M4 6h16v14H4zM8 3v5m8-5v5M4 10h16m-11 5h2m3 0h2"/>
            @break
        @case('movimientos')
            <path d="M4 8h16m-4-4 4 4-4 4M20 16H4m4-4-4 4 4 4"/>
            @break
        @case('requisiciones')
            <path d="M9 5H6v16h12V5h-3M9 3h6v4H9zM9 12h6m-6 4h6"/>
            @break
        @case('historial')
            <path d="M3 11a9 9 0 1 1 2.6 7M3 5v6h6m3-4v5l3 2"/>
            @break
        @case('ordenes')
            <path d="M6 4h9l4 4v12H6zM14 4v5h5M9 13h7m-7 3h5"/>
            @break
        @case('proceso')
            <path d="M14.7 6.3 17.5 9l3.1-3.1a5.1 5.1 0 0 1-6.8 6.8l-7.6 7.6a2.1 2.1 0 0 1-3-3l7.6-7.6a5.1 5.1 0 0 1 6.8-6.8l-2.9 3.4Z"/>
            @break
        @case('terminadas')
            <path d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-13 0 3 3 5-6"/>
            @break
        @case('nuevo')
            <path d="M5 3h10l4 4v14H5zM14 3v5h5m-7 3v6m-3-3h6"/>
            @break
        @case('reportes')
            <path d="M6 3h12v18H6zM9 8h6m-6 4h6m-6 4h4"/>
            @break
        @case('perfil')
            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m12-14a4 4 0 1 1-8 0 4 4 0 0 1 8 0Z"/>
            @break
        @case('inicio')
            <path d="M3 10l9-7 9 7v10h-6v-6H9v6H3z"/>
            @break
        @case('atajos')
            <path d="m13 2-8 12h6l-1 8 9-12h-6l1-8Z"/>
            @break
        @case('ajustes')
            <path d="M4 7h6m4 0h6M4 17h10m4 0h2M10 4v6m4 4v6"/>
            @break
        @case('pendientes')
            <path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9m-8 12a2 2 0 0 0 4 0"/>
            @break
        @default
            <path d="m9 6 6 6-6 6"/>
    @endswitch
</svg>
