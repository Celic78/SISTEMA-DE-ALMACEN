<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;

class NotificacionController extends Controller
{
    public function abrir(Request $request, string $notification): RedirectResponse
    {
        /** @var DatabaseNotification $notificacion */
        $notificacion = $request->user()->notifications()->findOrFail($notification);
        $notificacion->markAsRead();

        $url = $notificacion->data['url'] ?? route('dashboard');
        $host = is_string($url) ? parse_url($url, PHP_URL_HOST) : null;

        abort_if($host !== null && $host !== $request->getHost(), 404);

        return redirect()->to($url);
    }
}
