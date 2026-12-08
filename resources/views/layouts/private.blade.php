<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Panel') · SIRE-M</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="{{ asset('mantresc.css').'?v=ordenes-4-menu-lateral-3' }}">
    <script src="{{ asset('mantresc-theme.js') }}"></script>
    @stack('styles')
</head>
<body class="workspace-body">
    @php
        $persona = auth()->user();
        $rolPerfil = match ($persona->email_tipo) {
            'alumno' => 'Alumno',
            'profesor' => 'Profesor',
            'coordinador' => 'Coordinador',
            'tecnico' => 'Técnico',
            'almacen' => 'Almacén',
            default => $persona->isAdmin() ? 'Administrador' : 'Solicitante',
        };
        $enlaces = match ($persona->email_tipo) {
            'coordinador' => ['coordinacion.index' => 'Incidencias', 'coordinacion.cuadrillas' => 'Cuadrillas', 'coordinacion.registros' => 'Perfiles', 'coordinacion.ubicaciones' => 'Edificios y espacios', 'coordinacion.avisos.index' => 'Avisos de mantenimiento', 'coordinacion.movimientos' => 'Entradas / Salidas', 'reportes.create' => 'Nuevo reporte', 'reportes.index' => 'Mis reportes'],
            'tecnico' => ['cuadrillas.index' => 'Órdenes asignadas'],
            'almacen' => [],
            default => ['reportes.create' => 'Nuevo reporte', 'reportes.index' => 'Mis reportes', 'reportes.estado' => 'Estado de reporte'],
        };
    @endphp
    <div class="workspace">
        <aside class="workspace-sidebar" aria-label="Panel de usuario">
            <div class="workspace-sidebar-header">
                <div class="brand">
                    <img class="brand-mark" src="{{ asset('mantresc-logo.png') }}" alt="" width="72" height="72">
                    <span class="workspace-brand-name">
                        <a class="workspace-brand-link" href="{{ route('home') }}">SIRE-M</a>
                        <small class="workspace-role-label">{{ $rolPerfil }}</small>
                    </span>
                </div>
                <details class="workspace-mobile-menu">
                    <summary class="button workspace-menu-toggle">
                        <span class="workspace-menu-open">Menú</span>
                        <span class="workspace-menu-close">Cerrar menú</span>
                    </summary>
                    <div class="workspace-drawer">
                        <div class="workspace-menu">
                            @include('partials.menu-modulos')
                        </div>
                    </div>
                </details>
            </div>
            <div class="workspace-menu workspace-desktop-menu">
                @include('partials.menu-modulos')
            </div>
        </aside>
        <main class="workspace-content">
            <header class="workspace-topbar">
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
                    @if ($solicitudesDeAccesoPendientes || $reportesPendientesDeRevision)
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
    <script src="{{ asset('mantresc-menu.js').'?v=menu-lateral-2' }}" defer></script>
    <script src="{{ asset('mantresc-visor.js') }}" defer></script>
    <script type="module" src="{{ asset('mantresc-live.js').'?v=4' }}"></script>
    @stack('scripts')
</body>
</html>
