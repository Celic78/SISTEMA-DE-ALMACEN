@extends('layouts.public')

@section('body-class', 'site-home')

@php
    $usuarioAutorizado = auth()->check() && app(\App\Services\AuthService::class)->puedeUsarCuenta(auth()->user());
    $acceso = $usuarioAutorizado ? route('dashboard') : route('login');
@endphp

@section('access-header')
    <div class="home-tools">
        <button class="theme-button" type="button" data-theme-toggle aria-label="Tema oscuro" aria-pressed="false">
            <svg class="theme-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/></svg>
            <svg class="theme-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M21 13A9 9 0 0 1 11 3a9 9 0 1 0 10 10Z"/></svg>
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
            <p>Reporta incidentes, da seguimiento y contribuye al mantenimiento de tu escuela de forma ordenada, sencilla y transparente.</p>
            <svg class="home-school-illustration" viewBox="0 0 560 220" role="img" aria-label="Ilustración de una escuela">
                <path class="school-ground" d="M35 190h490M64 190c10-26 34-26 45 0m347 0c10-26 34-26 45 0"/>
                <path d="M68 111h96v79H68zm328 0h96v79h-96zM164 112l116-70 116 70v78H164z"/>
                <path d="M142 112h276L280 34z"/>
                <path d="M267 190v-52a13 13 0 0 1 26 0v52M186 129h40v30h-40zm147 0h40v30h-40zM88 128h42v28H88zm342 0h42v28h-42z"/>
                <path class="school-accent" d="M280 34V12m0 0 28 8-28 9M70 111h94m232 0h94"/>
                <path class="school-ground" d="M42 190c10-19 25-19 35 0m391 0c10-19 25-19 35 0"/>
            </svg>
            <div class="home-actions">
                <a class="button button-primary" href="{{ $acceso }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M14 4h6v6m-1-5-9 9m3-8H6a2 2 0 0 0-2 2v10a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-7"/></svg>
                    {{ $usuarioAutorizado ? 'Ir a mi panel' : 'Iniciar sesión' }}
                </a>
                <a class="button button-outline" href="{{ route('servicios') }}">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m12 3 9 5-9 5-9-5 9-5Zm-9 9 9 5 9-5M3 16l9 5 9-5"/></svg>
                    Ver módulos
                </a>
            </div>
        </div>
        <aside class="hero-guide" id="pasos" tabindex="-1" aria-labelledby="hero-guide-title">
            <h2 id="hero-guide-title">Del reporte a la solución</h2>
            <p class="hero-guide-intro">Un proceso simple y con seguimiento para atender las necesidades de tu escuela.</p>
            <ol>
                <li>
                    <span class="guide-number">1</span>
                    <span class="guide-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v5M15 3v5h4M8 12h5M8 16h4m-7 5h9m4-6 3 3-5 5-3-3 5-5Z"/></svg></span>
                    <span class="guide-divider" aria-hidden="true"></span>
                    <span class="guide-copy"><strong>Reporta un incidente</strong><span>Registra el problema o necesidad de mantenimiento en tu escuela.</span></span>
                </li>
                <li>
                    <span class="guide-number">2</span>
                    <span class="guide-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5"/></svg></span>
                    <span class="guide-divider" aria-hidden="true"></span>
                    <span class="guide-copy"><strong>Da seguimiento</strong><span>Consulta el estado de tu reporte en todo momento.</span></span>
                </li>
                <li>
                    <span class="guide-number">3</span>
                    <span class="guide-icon" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="m14 7 3-3a4 4 0 0 1-5 5L7 14a3 3 0 1 0 3 3l5-5a4 4 0 0 0 5-5l-3 3-3-3ZM4 20l5-5m6-7 3 3"/></svg></span>
                    <span class="guide-divider" aria-hidden="true"></span>
                    <span class="guide-copy"><strong>Recibe una solución</strong><span>El equipo de mantenimiento atiende y soluciona el reporte.</span></span>
                </li>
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
