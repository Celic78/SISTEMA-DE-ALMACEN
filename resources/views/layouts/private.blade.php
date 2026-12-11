<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel') · SIRE-M</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('mantresc.css').'?v=inicio-panel-1' }}">
    <script src="{{ asset('mantresc-theme.js') }}"></script>
    @stack('styles')
</head>
<body class="workspace-body">
    @php
        $persona = auth()->user();
        $rolPerfil = match ($persona->email_tipo) {
            'personal' => $persona->area ?: 'Personal',
            'alumno' => 'Personal no habilitado',
            'profesor' => 'Profesor',
            'coordinador' => 'Coordinador',
            'tecnico' => 'Técnico',
            'almacen' => 'Almacén',
            default => $persona->isAdmin() ? 'Administrador' : 'Solicitante',
        };
        $enlaces = ['dashboard' => 'Inicio'] + match ($persona->email_tipo) {
            'coordinador' => ['coordinacion.index' => 'Incidencias', 'coordinacion.reportes-incidencias' => 'Reportes de incidencias', 'coordinacion.actividad' => 'Actividad del sistema', 'coordinacion.cuadrillas' => 'Cuadrillas', 'coordinacion.registros' => 'Perfiles', 'coordinacion.ubicaciones' => 'Edificios y espacios', 'coordinacion.avisos.index' => 'Avisos de mantenimiento', 'coordinacion.inventario' => 'Inventario de materiales', 'coordinacion.movimientos' => 'Entradas / Salidas', 'coordinacion.requisiciones' => 'Requisiciones', 'reportes.create' => 'Nuevo reporte', 'reportes.index' => 'Mis reportes', 'coordinacion.historial' => 'Historial'],
            'tecnico' => ['cuadrillas.index' => 'Órdenes asignadas', 'reportes.create' => 'Nuevo reporte', 'reportes.index' => 'Mis reportes'],
            'almacen' => ['reportes.create' => 'Nuevo reporte', 'reportes.index' => 'Mis reportes', 'reportes.estado' => 'Estado de reporte'],
            'personal' => ['reportes.create' => 'Nuevo reporte', 'reportes.index' => 'Mis reportes', 'reportes.estado' => 'Estado de reporte'],
            default => ['reportes.create' => 'Nuevo reporte', 'reportes.index' => 'Mis reportes', 'reportes.estado' => 'Estado de reporte'],
        };
    @endphp
    <div class="workspace">
        <aside class="workspace-sidebar" id="workspace-sidebar" aria-label="Panel de usuario">
            <div class="workspace-sidebar-header">
                <div class="brand">
                    <img class="brand-mark" src="{{ asset('mantresc-logo.png') }}" alt="" width="72" height="72">
                    <span class="workspace-brand-name">
                        <a class="workspace-brand-link" href="{{ route('home') }}">SIRE-M</a>
                        <small class="workspace-role-label">{{ $rolPerfil }}</small>
                    </span>
                </div>
            </div>
            <div class="workspace-menu">
                @include('partials.menu-modulos')
            </div>
        </aside>
        <button type="button" class="workspace-menu-backdrop" data-close-workspace-menu aria-label="Cerrar menú" hidden></button>
        <main class="workspace-content">
            <header class="workspace-topbar">
                <button type="button" class="workspace-menu-toggle" data-workspace-menu-toggle aria-controls="workspace-sidebar" aria-expanded="false" aria-label="Abrir menú">
                    <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                @include('partials.avatar-perfil', ['usuario' => $persona])
                <div class="workspace-identity">
                    <strong>{{ $persona->name }}</strong>
                    <a href="{{ route('perfil.show') }}" class="workspace-profile-link" @if (request()->routeIs('perfil.show')) aria-current="page" @endif>Ver perfil</a>
                </div>
                <button type="button" class="theme-button" data-theme-toggle aria-label="Tema oscuro" aria-pressed="false">
                    <span>Claro</span>
                    <span class="theme-track" aria-hidden="true"></span>
                    <span>Oscuro</span>
                </button>
            </header>
            @isset($solicitudesDeAccesoPendientes, $reportesPendientesDeRevision)
                <div data-live-notifications aria-live="polite">
                    @if ($solicitudesDeAccesoPendientes || $reportesPendientesDeRevision || $ordenesPorAutorizar)
                        <nav class="pending-notifications" aria-label="Notificaciones pendientes">
                            @if ($solicitudesDeAccesoPendientes)
                                <a class="pending-notification pending-notification-access" href="{{ route('coordinacion.registros') }}">
                                    <strong>{{ $solicitudesDeAccesoPendientes }}</strong>
                                    {{ $solicitudesDeAccesoPendientes === 1 ? 'Solicitud de acceso pendiente' : 'Solicitudes de acceso pendientes' }}
                                </a>
                            @endif
                            @if ($reportesPendientesDeRevision)
                                <a class="pending-notification pending-notification-reports" href="{{ route('coordinacion.index', ['estado' => 'nuevas']) }}">
                                    <strong>{{ $reportesPendientesDeRevision }}</strong>
                                    {{ $reportesPendientesDeRevision === 1 ? 'Reporte por revisar' : 'Reportes por revisar' }}
                                </a>
                            @endif
                            @if ($ordenesPorAutorizar)
                                <a class="pending-notification pending-notification-reports" href="{{ route('coordinacion.index', ['estado' => 'autorizaciones']) }}">
                                    <strong>{{ $ordenesPorAutorizar }}</strong> {{ $ordenesPorAutorizar === 1 ? 'Orden por autorizar' : 'Órdenes por autorizar' }}
                                </a>
                            @endif
                        </nav>
                    @endif
                </div>
            @endisset
            @isset($requisicionesPorAprobar)
                <div data-live-notifications aria-live="polite">
                @if ($requisicionesPorAprobar > 0)
                <nav class="pending-notifications" aria-label="Requisiciones pendientes">
                    <a class="pending-notification pending-notification-reports" href="{{ route('almacen.requisiciones') }}">
                        <strong>{{ $requisicionesPorAprobar }}</strong> {{ $requisicionesPorAprobar === 1 ? 'Requisición por aprobar' : 'Requisiciones por aprobar' }}
                    </a>
                </nav>
                @endif
                </div>
            @endisset
            @isset($asignacionesPendientes)
                <div data-live-notifications aria-live="polite">
                    @if ($asignacionesPendientes->isNotEmpty())
                        <nav class="pending-notifications" aria-label="Órdenes pendientes de atención">
                            @foreach ($asignacionesPendientes as $asignacion)
                                <a class="pending-notification pending-notification-reports" href="{{ route('cuadrillas.index') }}#orden-{{ $asignacion->getKey() }}">
                                    Orden #{{ $asignacion->getKey() }} asignada
                                    @if ($companero = $asignacion->nombreCompaneroTecnico((int) $persona->id))
                                        · Trabajarás con {{ $companero }}
                                    @endif
                                </a>
                            @endforeach
                        </nav>
                    @endif
                </div>
            @endisset
            @yield('content')
        </main>
    </div>
    <script>
        (() => {
            const workspace = document.querySelector('.workspace');
            const sidebar = document.getElementById('workspace-sidebar');
            const toggle = document.querySelector('[data-workspace-menu-toggle]');
            const backdrop = document.querySelector('[data-close-workspace-menu]');
            const mobileQuery = window.matchMedia('(max-width: 900px)');

            if (!workspace || !sidebar || !toggle || !backdrop) {
                return;
            }

            const setMenuOpen = (isOpen, returnFocus = false) => {
                const shouldOpen = mobileQuery.matches && isOpen;
                workspace.classList.toggle('is-menu-open', shouldOpen);
                document.body.classList.toggle('workspace-menu-open', shouldOpen);
                toggle.setAttribute('aria-expanded', String(shouldOpen));
                toggle.setAttribute('aria-label', shouldOpen ? 'Cerrar menú' : 'Abrir menú');
                sidebar.setAttribute('aria-hidden', String(mobileQuery.matches && !shouldOpen));
                backdrop.hidden = !shouldOpen;

                if (shouldOpen) {
                    sidebar.querySelector('nav a')?.focus({ preventScroll: true });
                } else if (returnFocus) {
                    toggle.focus({ preventScroll: true });
                }
            };

            toggle.addEventListener('click', () => {
                setMenuOpen(toggle.getAttribute('aria-expanded') !== 'true');
            });
            backdrop.addEventListener('click', () => setMenuOpen(false, true));
            sidebar.querySelectorAll('nav a').forEach((link) => {
                link.addEventListener('click', () => setMenuOpen(false));
            });
            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
                    setMenuOpen(false, true);
                }
            });
            mobileQuery.addEventListener('change', () => setMenuOpen(false));
            setMenuOpen(false);
        })();
    </script>
    <script src="{{ asset('mantresc-visor.js') }}" defer></script>
    <script type="module" src="{{ asset('mantresc-live.js').'?v=5' }}"></script>
    @stack('scripts')
</body>
</html>
