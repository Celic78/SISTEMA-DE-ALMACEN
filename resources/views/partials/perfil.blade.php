@extends('layouts.private')

@section('title', 'Mi perfil')

@section('content')
    <section class="access-card profile-card">
        <h1>Mi perfil</h1>
        @include('partials.alerts')
        <div class="profile-layout">
            <dl class="profile-data">
                <dt>Mi nombre</dt>
                <dd>{{ auth()->user()->name }}</dd>
                <dt>Correo institucional</dt>
                <dd>{{ auth()->user()->email }}</dd>
            </dl>
            <div class="profile-photo">
                @include('partials.avatar-perfil', ['usuario' => auth()->user()])
                <form method="POST" action="{{ route('perfil.foto.actualizar') }}" enctype="multipart/form-data" class="profile-photo-form">
                    @csrf
                    <label for="foto_perfil" class="button button-secondary profile-photo-picker">
                        <span class="profile-photo-pick">Agregar foto de perfil</span>
                        <span class="profile-photo-picked">Cambiar imagen seleccionada</span>
                        <input id="foto_perfil" name="foto_perfil" type="file" accept="image/jpeg,image/png,image/webp" required>
                    </label>
                    <button class="button button-primary" type="submit">Guardar foto</button>
                </form>
            </div>
        </div>
    </section>
@endsection
