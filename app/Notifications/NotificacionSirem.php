<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NotificacionSirem extends Notification
{
    public function __construct(
        public string $titulo,
        public string $mensaje,
        public string $url,
        public string $evento
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->titulo.' · SIRE-M')
            ->greeting('Hola, '.$notifiable->name)
            ->line($this->mensaje)
            ->action('Abrir SIRE-M', $this->url)
            ->salutation('Sistema de Reportes Escolares y Mantenimiento');
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'titulo' => $this->titulo,
            'mensaje' => $this->mensaje,
            'url' => $this->url,
            'evento' => $this->evento,
        ];
    }
}
