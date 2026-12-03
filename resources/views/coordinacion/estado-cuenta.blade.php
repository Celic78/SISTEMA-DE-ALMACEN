@if (in_array($cuenta->estado_registro, ['aprobado', 'desactivado'], true) && $cuenta->permiteGestionDeAccesoPor(auth()->user()))
    @php($desactivada = $cuenta->estado_registro === 'desactivado')
    <form method="POST" action="{{ route('coordinacion.cuentas.estado', $cuenta) }}" class="mt-3">
        @csrf
        @method('PATCH')
        <button class="button {{ $desactivada ? 'button-primary' : 'button-secondary' }}" type="submit"
            name="estado" value="{{ $desactivada ? 'aprobado' : 'desactivado' }}">
            {{ $desactivada ? 'Reactivar cuenta' : 'Desactivar cuenta' }}
        </button>
    </form>
@endif
