@extends('layouts.private')

@section('title', 'Perfiles')

@include('coordinacion.tabla-compacta-estilos')

@section('content')
    <h1 class="mb-4 text-2xl font-bold">Perfiles</h1>
    @include('partials.alerts')
    <section class="mb-6" aria-labelledby="solicitudes-acceso">
        <h2 id="solicitudes-acceso" class="mb-3 text-lg font-bold">Solicitudes de acceso</h2>
        @if ($usuarios->isNotEmpty())
            <div class="warehouse-table-wrap compact-register mb-4 rounded-xl border border-slate-200 bg-white" role="region" aria-label="Solicitudes de acceso" tabindex="0">
                <table class="warehouse-table">
                    <thead>
                        <tr>
                            <th scope="col">Nombre</th>
                            <th scope="col">Correo institucional</th>
                            <th scope="col">Rol</th>
                            <th scope="col">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($usuarios as $usuario)
                            <tr>
                                <th scope="row">{{ $usuario->name }}</th>
                                <td>{{ $usuario->email }}</td>
                                <td>{{ ucfirst($usuario->email_tipo ?? 'Sin rol') }}</td>
                                <td>
                                    <form method="POST" action="{{ route('coordinacion.registros.decidir', $usuario) }}" class="flex flex-wrap gap-2">
                                        @csrf
                                        <button class="button button-primary" type="submit" name="decision" value="aprobado">Aceptar</button>
                                        <button class="button button-secondary" type="submit" name="decision" value="rechazado">Rechazar</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p>No hay solicitudes pendientes.</p>
        @endif
        {{ $usuarios->withQueryString()->links() }}
    </section>
    <section class="mb-6 rounded-xl border border-slate-200 bg-white p-4" aria-labelledby="alta-personal">
        <h2 id="alta-personal" class="font-bold">Crear cuenta</h2>
        <p class="mt-1 text-sm text-slate-600">Entrega la contraseña temporal a su titular. El sistema le pedirá cambiarla al entrar por primera vez.</p>
        <form method="POST" action="{{ route('coordinacion.personal.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2">
            @csrf
            <label class="grid gap-1">Nombre completo <input class="rounded border p-2" name="name" maxlength="255" value="{{ old('name') }}" required></label>
            <label class="grid gap-1">Rol institucional
                <select class="rounded border p-2" name="rol" required>
                    <option value="alumno" @selected(old('rol') === 'alumno')>Alumno</option>
                    <option value="tecnico" @selected(old('rol') === 'tecnico')>Técnico</option>
                    <option value="profesor" @selected(old('rol') === 'profesor')>Profesor</option>
                    <option value="almacen" @selected(old('rol') === 'almacen')>Almacén</option>
                </select>
            </label>
            <label class="grid gap-1">Correo institucional (matrícula@rol.uptex.edu.mx) <input class="rounded border p-2" name="email" type="email" maxlength="254" value="{{ old('email') }}" required></label>
            <label class="grid gap-1">Contraseña temporal <input class="rounded border p-2" name="password" type="password" minlength="8" maxlength="20" autocomplete="new-password" required></label>
            <div><button class="button button-primary">Crear cuenta</button></div>
        </form>
    </section>
    <section aria-labelledby="directorio-cuentas">
        <h2 id="directorio-cuentas" class="mb-3 text-lg font-bold">Cuentas del sistema</h2>
        @if ($rolesDirectorio->isNotEmpty())
            <nav class="mb-4 flex flex-wrap gap-2" aria-label="Roles del directorio">
                @foreach ($rolesDirectorio as $idRol => $etiqueta)
                    <a class="button {{ $rolDirectorio === (string) $idRol ? 'button-primary' : 'button-secondary' }}"
                        href="{{ route('coordinacion.registros', ['rol_directorio' => $idRol]) }}#directorio-cuentas"
                        @if ($rolDirectorio === (string) $idRol) aria-current="page" @endif>{{ $etiqueta }}</a>
                @endforeach
            </nav>
        @endif
        @if ($cuentas)
            <h3 class="mb-3 font-bold">{{ $rolesDirectorio->get($rolDirectorio) }}</h3>
            @include('coordinacion.buscar-persona', [
                'rutaDirectorio' => 'coordinacion.registros',
                'parametrosDirectorio' => ['rol_directorio' => $rolDirectorio],
                'anclaDirectorio' => '#directorio-cuentas',
            ])
            @if ($cuentas->isNotEmpty())
                <div class="warehouse-table-wrap compact-register mb-4 rounded-xl border border-slate-200 bg-white" role="region" aria-label="Perfiles del rol seleccionado" tabindex="0">
                    <table class="warehouse-table">
                        <thead>
                            <tr>
                                <th scope="col">Nombre</th>
                                <th scope="col">Correo institucional</th>
                                <th scope="col">Roles</th>
                                <th scope="col">Estado</th>
                                <th scope="col">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($cuentas as $cuenta)
                                <tr>
                                    <th scope="row">{{ $cuenta->name }}</th>
                                    <td>{{ $cuenta->email }}</td>
                                    <td>{{ $cuenta->roles->pluck('nombre_rol')->join(', ') ?: ucfirst($cuenta->email_tipo ?? 'Sin rol') }}</td>
                                    <td>{{ match ($cuenta->estado_registro) {
                                        'aprobado' => 'Cuenta activa',
                                        'desactivado' => 'Cuenta desactivada',
                                        'pendiente' => 'Solicitud pendiente',
                                        'rechazado' => 'Solicitud rechazada',
                                        default => 'Estado sin definir',
                                    } }}</td>
                                    <td>@include('coordinacion.estado-cuenta', ['cuenta' => $cuenta])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p>{{ $buscar === '' ? 'No hay cuentas registradas.' : 'No hay cuentas que coincidan con la búsqueda.' }}</p>
            @endif
            {{ $cuentas->fragment('directorio-cuentas')->links() }}
        @elseif ($rolesDirectorio->isNotEmpty())
            <p>Selecciona un rol para ver sus cuentas.</p>
        @else
            <p>No hay cuentas registradas.</p>
        @endif
    </section>
@endsection