@extends('layouts.private')

@section('title', 'Inicio')

@section('content')
    <div class="home-dashboard">
        <section class="home-notifications" data-live-notifications aria-live="polite" aria-label="Notificaciones">
            <h1>Notificaciones</h1>
            @forelse ($notificaciones as $notificacion)
                <a class="home-notification" href="{{ $notificacion['url'] }}">
                    <strong>{{ $notificacion['cantidad'] }}</strong>
                    <span>{{ $notificacion['texto'] }}</span>
                    <span class="home-notification-arrow" aria-hidden="true">›</span>
                </a>
            @empty
                <p class="home-notifications-empty">No tienes notificaciones pendientes.</p>
            @endforelse
        </section>

        <section class="home-stats" aria-label="Resumen del sistema">
            @foreach ($indicadores as $indicador)
                <a class="home-stat home-stat-{{ $indicador['color'] }}" href="{{ $indicador['url'] }}">
                    <span class="home-stat-icon" aria-hidden="true">{{ $indicador['icono'] }}</span>
                    <span class="home-stat-copy">
                        <strong>{{ number_format($indicador['cantidad']) }}</strong>
                        <span>{{ $indicador['etiqueta'] }}</span>
                    </span>
                    <span class="home-stat-arrow" aria-hidden="true">›</span>
                </a>
            @endforeach
        </section>

        <div class="home-sections @if (count($secciones) === 1) home-sections-single @endif">
            @foreach ($secciones as $seccion)
                <section class="home-panel" aria-labelledby="home-panel-{{ $loop->index }}">
                    <div class="home-panel-heading">
                        <h2 id="home-panel-{{ $loop->index }}"><span aria-hidden="true">{{ $loop->first ? '⌁' : '◷' }}</span>{{ $seccion['titulo'] }}</h2>
                        <a class="home-panel-action" href="{{ $seccion['url'] }}">{{ $seccion['accion'] }}</a>
                    </div>
                    @forelse ($seccion['filas'] as $fila)
                        <a class="home-activity-row" href="{{ $fila['url'] }}">
                            <span class="home-activity-dot" aria-hidden="true"></span>
                            <span class="home-activity-text">{{ $fila['texto'] }}</span>
                            @if (! empty($fila['fecha']))
                                @php($fechaActividad = \Illuminate\Support\Carbon::parse($fila['fecha']))
                                <time datetime="{{ $fechaActividad->toAtomString() }}">{{ $fechaActividad->timezone('America/Mexico_City')->format('d/m/Y H:i') }}</time>
                            @endif
                        </a>
                    @empty
                        <div class="home-empty">
                            <span aria-hidden="true">▤</span>
                            <p>{{ $seccion['vacio'] }}</p>
                        </div>
                    @endforelse
                </section>
            @endforeach
        </div>

        <section class="home-quick-access" aria-labelledby="home-quick-access-title">
            <h2 id="home-quick-access-title"><span aria-hidden="true">ϟ</span> Accesos rápidos</h2>
            <div class="home-quick-grid">
                @foreach ($accesos as $acceso)
                    <a class="home-quick-link" href="{{ $acceso['url'] }}">
                        <span class="home-quick-icon" aria-hidden="true">{{ $acceso['icono'] }}</span>
                        <span>{{ $acceso['titulo'] }}</span>
                        <span class="home-quick-arrow" aria-hidden="true">›</span>
                    </a>
                @endforeach
            </div>
        </section>
    </div>
@endsection
