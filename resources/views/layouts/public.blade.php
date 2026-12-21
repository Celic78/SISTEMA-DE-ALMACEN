<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Sistema de Reportes Escolares y Mantenimiento') · SIRE-M</title>
    <link rel="stylesheet" href="{{ asset('mantresc.css') }}?v={{ filemtime(public_path('mantresc.css')) }}">
    <script src="{{ asset('mantresc-theme.js') }}"></script>
    <link rel="stylesheet" href="{{ asset('mantresc-acceso.css') }}?v={{ filemtime(public_path('mantresc-acceso.css')) }}">
    <script defer src="{{ asset('mantresc-acceso.js') }}?v={{ filemtime(public_path('mantresc-acceso.js')) }}"></script>
</head>
<body class="site-public @yield('body-class')">
    <a class="skip-main" href="#contenido-principal">Saltar al contenido</a>
    <header class="site-header">
        <div class="site-container navigation">
            <a class="brand" href="{{ route('home') }}">
                <img class="brand-mark" src="{{ asset('mantresc-logo.png') }}" alt="" width="72" height="72">
                <span>
                    SIRE-M
                    <small>Sistema de Reportes Escolares y Mantenimiento</small>
                </span>
            </a>
            @php($usuarioAutorizado = auth()->check() && app(\App\Services\AuthService::class)->puedeUsarCuenta(auth()->user()))
            <div class="public-header-tools">
                <button class="theme-button public-theme-button" type="button" data-theme-toggle aria-label="Tema oscuro" aria-pressed="false">
                    <svg class="theme-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>
                    <svg class="theme-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M21 13A9 9 0 0 1 11 3a9 9 0 1 0 10 10Z"/></svg>
                </button>
                <button class="public-menu-toggle" type="button" data-public-menu-toggle aria-controls="public-navigation" aria-expanded="false" aria-label="Abrir menú" hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
            </div>
            <nav class="public-nav" id="public-navigation" aria-label="Navegación principal">
                <a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif>Inicio</a>
                <a href="{{ route('servicios') }}" @if (request()->routeIs('servicios')) aria-current="page" @endif>Módulos</a>
                <a href="{{ route('home') }}#avisos">Avisos</a>
                @if ($usuarioAutorizado)
                    <a href="{{ route('dashboard') }}">Mi panel</a>
                @else
                    <a href="{{ route('login') }}" @if (request()->routeIs('login', 'register', 'password.*')) aria-current="page" @endif>Iniciar sesión</a>
                @endif
            </nav>
        </div>
    </header>
    <button class="public-menu-backdrop" data-public-menu-backdrop tabindex="-1" type="button" aria-label="Cerrar menú" hidden></button>
    <main id="contenido-principal" tabindex="-1" class="site-container">
        @yield('content')
    </main>
    <footer class="site-container site-footer public-footer">
        <span>SIRE-M · Sistema de Reportes Escolares y Mantenimiento</span>
        <nav aria-label="Información sobre datos personales">
            <button type="button" class="notice-link" aria-haspopup="dialog" aria-controls="privacidad">Aviso de privacidad</button>
            <button type="button" class="notice-link" aria-haspopup="dialog" aria-controls="cookies">Aviso de cookies</button>
        </nav>
    </footer>
    @include('public.avisos-legales')
    <script>
        (() => {
            const menu = document.getElementById('public-navigation');
            const toggle = document.querySelector('[data-public-menu-toggle]');
            const backdrop = document.querySelector('[data-public-menu-backdrop]');
            const mobile = window.matchMedia('(max-width: 760px)');

            if (!menu || !toggle || !backdrop) return;

            const setOpen = (open) => {
                const visible = mobile.matches && open;
                toggle.hidden = !mobile.matches;
                menu.classList.toggle('is-open', visible);
                menu.inert = mobile.matches && !visible;
                menu.setAttribute('aria-hidden', String(mobile.matches && !visible));
                toggle.setAttribute('aria-expanded', String(visible));
                toggle.setAttribute('aria-label', visible ? 'Cerrar menú' : 'Abrir menú');
                document.querySelectorAll('main, footer, .skip-main').forEach(element => { element.inert = visible; });
                backdrop.hidden = !visible;
                document.body.classList.toggle('public-menu-open', visible);
                if (visible && open) menu.querySelector('a')?.focus();
            };

            toggle.addEventListener('click', () => {
                const opening = toggle.getAttribute('aria-expanded') !== 'true';
                setOpen(opening);
                if (!opening) toggle.focus();
            });
            backdrop.addEventListener('click', () => {
                setOpen(false);
                toggle.focus();
            });
            menu.querySelectorAll('a').forEach((link) => link.addEventListener('click', () => {
                const target = new URL(link.href, window.location.href);
                const current = new URL(window.location.href);
                const samePage = target.origin === current.origin
                    && target.pathname === current.pathname
                    && target.search === current.search;

                // No marques el enlace como inert mientras se procesa su navegación.
                // Para enlaces a la página actual (Inicio, Avisos, o el apartado activo),
                // espera al cambio de URL/fragmento y después cierra el panel.
                if (samePage) {
                    window.setTimeout(() => {
                        setOpen(false);
                        toggle.focus();
                    }, 120);
                }
            }));
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
                    setOpen(false);
                    toggle.focus();
                }
            });
            mobile.addEventListener('change', () => setOpen(false));
            setOpen(false);
        })();
    </script>
    @stack('scripts')
</body>
</html>
