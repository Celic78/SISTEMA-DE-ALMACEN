<?php

namespace App\Services;

use App\Models\User;
use App\Notifications\NotificacionSirem as Notificacion;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class NotificacionesSirem
{
    public function coordinacion(): Collection
    {
        return User::query()->where('email_tipo', 'coordinador')
            ->where('estado_registro', 'aprobado')->get();
    }

    public function almacen(): Collection
    {
        return User::query()->where('email_tipo', 'almacen')
            ->where('estado_registro', 'aprobado')->get();
    }

    /**
     * @param  iterable<User>  $destinatarios
     */
    public function enviar(
        iterable $destinatarios,
        string $titulo,
        string $mensaje,
        string|Closure $url,
        string $evento,
        ?User $excluir = null
    ): void {
        $usuarios = collect($destinatarios)
            ->filter(fn (mixed $usuario): bool => $usuario instanceof User)
            ->unique(fn (User $usuario): int => (int) $usuario->getKey());

        foreach ($usuarios as $usuario) {
            if ($excluir?->is($usuario)) {
                continue;
            }

            try {
                $destino = $url instanceof Closure ? $url($usuario) : $url;
                $usuario->notify(new Notificacion($titulo, $mensaje, $destino, $evento));
            } catch (TransportExceptionInterface $exception) {
                report($exception);
            }
        }
    }
}
