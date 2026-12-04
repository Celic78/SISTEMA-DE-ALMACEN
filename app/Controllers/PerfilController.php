<?php

namespace App\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PerfilController extends Controller
{
    public function foto(Request $request): StreamedResponse
    {
        $ruta = $request->user()->foto_perfil;
        $disco = Storage::disk('local');

        abort_unless($ruta && $disco->exists($ruta), 404);

        return $disco->response($ruta, headers: ['Cache-Control' => 'private, no-store']);
    }

    public function actualizarFoto(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'foto_perfil' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $ruta = $datos['foto_perfil']->store('fotos-perfil', 'local');

        if ($ruta === false) {
            return back()->withErrors(['foto_perfil' => 'No se pudo guardar la foto. Inténtalo de nuevo.']);
        }

        try {
            $anterior = DB::transaction(function () use ($request, $ruta): ?string {
                $usuario = User::whereKey($request->user()->getKey())->lockForUpdate()->firstOrFail();
                $anterior = $usuario->foto_perfil;
                $usuario->foto_perfil = $ruta;
                $usuario->save();

                return $anterior;
            });
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($ruta);

            throw $exception;
        }

        if ($anterior !== null) {
            Storage::disk('local')->delete($anterior);
        }

        return redirect()->route('perfil.show')->with('status', 'Foto de perfil actualizada.');
    }
}
