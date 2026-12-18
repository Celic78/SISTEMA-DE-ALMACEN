@extends('layouts.public')

@section('body-class', 'site-home')

@php
    $usuarioAutorizado = auth()->check() && app(\App\Services\AuthService::class)->puedeUsarCuenta(auth()->user());
    $acceso = $usuarioAutorizado ? route('dashboard') : route('login');
@endphp

@section('access-header')
    <div class="home-tools">
        <button class="theme-button" type="button" data-theme-toggle aria-label="Tema oscuro" aria-pressed="false">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                <path class="moon" d="M21 13A9 9 0 0 1 11 3a9 9 0 1 0 10 10Z"/>
                <g class="sun">
                    <circle cx="12" cy="12" r="4"/>
                    <path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/>
                </g>
            </svg>
        </button>
        <nav class="home-nav" aria-label="Navegación principal">
            <a href="{{ route('home') }}" aria-current="page">Inicio</a>
            <a href="{{ route('servicios') }}">Módulos</a>
            <a href="#avisos">Avisos</a>
            <a href="{{ $acceso }}">{{ $usuarioAutorizado ? 'Mi panel' : 'Iniciar sesión' }}</a>
        </nav>
    </div>
@endsection
@section('content')
    <section class="hero" aria-labelledby="inicio-titulo">
        <div class="hero-copy">
            <h1 id="inicio-titulo">Mantenimiento escolar con seguimiento</h1>
            <p>Reporta fallas en aulas, mobiliario e instalaciones. Consulta el avance de cada reporte y los próximos mantenimientos.</p>
            <div class="home-actions">
                <a class="button button-primary" href="{{ $acceso }}">{{ $usuarioAutorizado ? 'Ir a mi panel' : 'Iniciar sesión' }}</a>
                <a href="#pasos">¿Cómo funciona?</a>
            </div>
        </div>
        <aside class="hero-guide" id="pasos" tabindex="-1" aria-labelledby="hero-guide-title">
            <h2 id="hero-guide-title">Del reporte a la solución</h2>
            <ol>
                <li><strong>Registra la falla</strong><span>Indica dónde ocurrió y describe el problema.</span></li>
                <li><strong>Adjunta una foto</strong><span>Muestra el daño para facilitar la revisión.</span></li>
                <li><strong>Consulta el avance</strong><span>Revisa el estado de tu reporte en el panel.</span></li>
            </ol>
        </aside>
    </section>

    <section class="section notices" id="avisos" tabindex="-1" aria-labelledby="avisos-titulo">
        <h2 id="avisos-titulo">Avisos de mantenimiento</h2>
        @if (count($avisos ?? []))
            @php($proximo = $avisos->first())
            <p>{{ $proximo->titulo }} · {{ \Illuminate\Support\Carbon::parse($proximo->fecha)->format('d/m/Y H:i') }} · Programado</p>
            <details>
                <summary>Ver todos ({{ count($avisos) }})</summary>
                @foreach ($avisos as $aviso)
                    @php($fecha = \Illuminate\Support\Carbon::parse($aviso->fecha))
                    <article>
                        <h3>{{ $aviso->titulo }}</h3>
                        <p><time datetime="{{ $fecha->toAtomString() }}">{{ $fecha->format('d/m/Y H:i') }}</time> · Programado</p>
                    </article>
                @endforeach
            </details>
        @else
            <p>Por el momento no hay avisos publicados.</p>
        @endif
    </section>
@endsection
