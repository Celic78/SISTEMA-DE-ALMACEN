<?php

namespace App\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\Rol;
use App\Models\User;
use App\Services\AuthService;
use App\Services\NotificacionesSirem;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class AuthController extends Controller
{
    private const LIMITE_DIARIO_CORREOS_RECUPERACION = 10;

    private const LIMITE_DIARIO_CORREOS_ALTA = 10;

    public function __construct(protected AuthService $authService) {}

    public function login(): View|RedirectResponse
    {
        return Auth::check() ? redirect()->route('dashboard') : view('auth.login');
    }

    public function autenticar(Request $request): RedirectResponse
    {
        $datos = $this->credenciales($request);

        try {
            $resultado = $this->authService->autenticar($datos['email'], $datos['password']);
        } catch (BusinessRuleException $exception) {
            throw ValidationException::withMessages(['email' => $exception->getMessage()]);
        }

        $recordar = $request->boolean('remember');
        Auth::login($resultado['user'], $recordar);
        $request->session()->regenerate();
        $request->session()->put('rol_activo', $resultado['rol_activo']);
        $request->session()->put('recordar_sesion', $recordar);

        if ($resultado['user']->debe_cambiar_password) {
            $request->session()->put('acceso_temporal', true);

            return redirect()->route('password.initial.edit');
        }

        return redirect()->to($resultado['redirect_url']);
    }

    public function crearPersonal(Request $request): RedirectResponse
    {
        abort_unless($request->user()->isCoordinador(), 403);

        $datos = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:254'],
            'rol' => ['required', 'in:personal,tecnico,profesor,almacen'],
            'area' => ['nullable', 'string', 'max:100'],
        ]);
        $email = mb_strtolower($datos['email']);

        DB::transaction(function () use ($datos, $email): void {
            if (User::where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'Ese correo ya está registrado.']);
            }

            $tipo = $datos['rol'];
            $usuario = new User([
                'name' => $datos['name'],
                'email' => $email,
                'password' => Str::random(48),
                'email_tipo' => $tipo,
                'area' => $tipo === 'personal' ? ($datos['area'] ?? null) : null,
            ]);
            $usuario->estado_registro = 'pendiente';
            $usuario->debe_cambiar_password = true;
            $usuario->save();
            $rol = Rol::firstOrCreate(['nombre_rol' => ucfirst($tipo)]);
            $usuario->roles()->attach($rol->getKey());
        });

        return redirect()->route('coordinacion.registros')->with('status', 'Correo precargado. Su titular podrá verificarlo y crear su contraseña desde Registrarse.');
    }

    public function mostrarCambioInicial(Request $request): View|RedirectResponse
    {
        return $request->user()->debe_cambiar_password
            ? view('auth.initial-password')
            : redirect()->route('dashboard');
    }

    public function cambiarPasswordInicial(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        if (! $usuario->debe_cambiar_password) {
            return redirect()->route('dashboard');
        }

        $datos = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:20', 'confirmed'],
        ]);
        if (Hash::check($datos['password'], $usuario->password)) {
            throw ValidationException::withMessages(['password' => 'Elige una contraseña distinta de la temporal.']);
        }

        $actualizada = User::whereKey($usuario->getKey())
            ->where('debe_cambiar_password', true)
            ->where('password', $usuario->password)
            ->update([
                'password' => Hash::make($datos['password']),
                'debe_cambiar_password' => false,
                'remember_token' => Str::random(60),
            ]);

        $this->logout($request);

        return redirect()->route('login')->with('status', $actualizada
            ? 'Contraseña guardada. Inicia sesión con tu nueva contraseña.'
            : 'Vuelve a iniciar sesión para continuar.');
    }

    public function registrar(Request $request): RedirectResponse
    {
        $datos = $request->validate(['email' => ['required', 'email', 'max:254']]);
        $email = mb_strtolower(trim($datos['email']));
        $usuario = User::where('email', $email)
            ->where('estado_registro', 'pendiente')
            ->where('debe_cambiar_password', true)
            ->whereIn('email_tipo', ['personal', 'profesor', 'tecnico', 'almacen'])
            ->first();

        if ($usuario !== null) {
            $codigo = DB::transaction(function () use ($email, $usuario): ?string {
                $actual = User::whereKey($usuario->getKey())->lockForUpdate()->first();
                if (! $actual || $actual->estado_registro !== 'pendiente' || ! $actual->debe_cambiar_password) {
                    return null;
                }

                $fecha = now('America/Mexico_City')->toDateString();
                $cupos = DB::table('cupos_correo_alta')->where('user_id', $actual->getKey());
                $cupo = $cupos->first();
                $envios = $cupo?->fecha === $fecha ? (int) $cupo->envios : 0;
                if ($envios >= self::LIMITE_DIARIO_CORREOS_ALTA) {
                    return null;
                }

                $tabla = DB::table(config('auth.passwords.users.table'))->where('email', $email);
                $anterior = $tabla->first();
                if ($anterior?->created_at && now()->lt(Carbon::parse($anterior->created_at)->addMinute())) {
                    return null;
                }

                $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $tabla->updateOrInsert(['email' => $email], [
                    'token' => '0:'.$this->firmaCodigo($email, $codigo),
                    'created_at' => now(),
                ]);
                $cupos->updateOrInsert(['user_id' => $actual->getKey()], [
                    'fecha' => $fecha,
                    'envios' => $envios + 1,
                ]);

                return $codigo;
            }, 3);

            if ($codigo !== null) {
                try {
                    Mail::raw("Tu código para activar tu cuenta de SIRE-M es: {$codigo}.\n\nEs válido durante 5 minutos.", function ($mensaje) use ($email): void {
                        $mensaje->to($email)->subject('Activa tu cuenta de SIRE-M');
                    });
                } catch (TransportExceptionInterface $exception) {
                    report($exception);
                }
            }
        }

        return redirect()->route('register')
            ->with('registro_email', $email)
            ->with('status', 'Si el correo fue precargado por Coordinación, recibirás un código válido durante 5 minutos para crear tu contraseña.');
    }

    public function completarRegistro(Request $request, NotificacionesSirem $notificaciones): RedirectResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'codigo' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
            'password' => ['required', 'string', 'max:20', PasswordRule::min(7)->mixedCase()->numbers()->symbols(), 'confirmed',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (self::contieneSecuenciasNumericas((string) $value)) {
                        $fail('La contraseña no puede contener cuatro o más dígitos consecutivos o repetidos.');
                    }
                },
            ],
        ]);
        $email = mb_strtolower(trim($datos['email']));

        $activado = DB::transaction(function () use ($email, $datos): bool {
            $usuario = User::where('email', $email)->lockForUpdate()->first();
            if (! $usuario || $usuario->estado_registro !== 'pendiente' || ! $usuario->debe_cambiar_password
                || ! in_array($usuario->email_tipo, ['personal', 'profesor', 'tecnico', 'almacen'], true)) {
                return false;
            }

            $tabla = DB::table(config('auth.passwords.users.table'))->where('email', $email);
            $registro = $tabla->first();
            if (! $registro?->created_at || now()->gte(Carbon::parse($registro->created_at)->addMinutes(5))) {
                return false;
            }

            [$intentos, $firma] = array_pad(explode(':', $registro->token, 2), 2, '');
            if ($firma === '' || (int) $intentos >= 5) {
                return false;
            }
            if (! hash_equals($firma, $this->firmaCodigo($email, $datos['codigo']))) {
                $tabla->update(['token' => ((int) $intentos + 1).':'.$firma]);

                return false;
            }

            $usuario->password = $datos['password'];
            $usuario->estado_registro = 'aprobado';
            $usuario->debe_cambiar_password = false;
            $usuario->email_verified_at = now();
            $usuario->setRememberToken(Str::random(60));
            $usuario->save();
            $tabla->delete();

            return true;
        }, 3);

        if (! $activado) {
            throw ValidationException::withMessages(['codigo' => 'El código no es válido o ha caducado. Solicita uno nuevo.']);
        }

        $cuentaActivada = User::where('email', $email)->first();
        if ($cuentaActivada !== null) {
            $notificaciones->enviar(
                $notificaciones->coordinacion(),
                'Cuenta de personal activada',
                $cuentaActivada->name.' activó su cuenta con el correo '.$cuentaActivada->email.'.',
                route('coordinacion.registros'),
                'cuenta_activada',
                $cuentaActivada
            );
        }

        return redirect()->route('login')->with('status', 'Cuenta activada. Ya puedes iniciar sesión con tu correo y contraseña.');
    }

    public function cambiarEstadoCuenta(Request $request, User $usuario, NotificacionesSirem $notificaciones): RedirectResponse
    {
        $datos = $request->validate(['estado' => ['required', 'in:aprobado,desactivado']]);
        $desactivar = $datos['estado'] === 'desactivado';

        DB::transaction(function () use ($request, $usuario, $datos, $desactivar): void {
            $cuenta = User::lockForUpdate()->findOrFail($usuario->getKey());
            abort_unless($cuenta->permiteGestionDeAccesoPor($request->user()), 403);
            abort_unless(in_array($cuenta->estado_registro, ['aprobado', 'desactivado'], true), 409);

            $cuenta->estado_registro = $datos['estado'];

            if ($desactivar) {
                $cuenta->setRememberToken(Str::random(60));
            }

            $cuenta->save();

            if ($desactivar && config('session.driver') === 'database') {
                DB::connection(config('session.connection'))->table(config('session.table'))
                    ->where('user_id', $cuenta->getKey())->delete();
            }
        });

        $notificaciones->enviar(
            [$usuario->fresh()],
            $desactivar ? 'Cuenta desactivada' : 'Cuenta reactivada',
            $desactivar
                ? 'Coordinación desactivó tu acceso a SIRE-M. Contacta a Coordinación si consideras que es un error.'
                : 'Coordinación reactivó tu acceso a SIRE-M. Ya puedes iniciar sesión.',
            route('login'),
            'estado_cuenta',
            $request->user()
        );

        return back()->with('status', $desactivar ? 'Cuenta desactivada.' : 'Cuenta reactivada.');
    }

    public function enviarRecuperacion(Request $request): RedirectResponse
    {
        $datos = $request->validate(['email' => ['required', 'string', 'max:254']]);
        $email = mb_strtolower($datos['email']);

        if ($this->authService->obtenerTipoCuentaDesdeEmail($email) !== null) {
            $codigo = DB::transaction(function () use ($email): ?string {
                $usuario = User::where('email', $email)->lockForUpdate()->first();
                if (! $usuario || $usuario->estado_registro !== 'aprobado' || $usuario->email_tipo === 'alumno') {
                    return null;
                }

                $tabla = DB::table(config('auth.passwords.users.table'))->where('email', $email);
                $anterior = $tabla->first();
                if ($anterior?->created_at && now()->lt(Carbon::parse($anterior->created_at)->addMinute())) {
                    return null;
                }

                $fecha = now('America/Mexico_City')->toDateString();
                $cupos = DB::table('cupos_correo_recuperacion')->where('user_id', $usuario->getKey());
                $cupo = $cupos->first();
                $envios = $cupo?->fecha === $fecha ? $cupo->envios : 0;
                if ($envios >= self::LIMITE_DIARIO_CORREOS_RECUPERACION) {
                    return null;
                }

                $cupos->updateOrInsert(['user_id' => $usuario->getKey()], [
                    'fecha' => $fecha,
                    'envios' => $envios + 1,
                ]);

                $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                $tabla->updateOrInsert(['email' => $email], [
                    'token' => '0:'.$this->firmaCodigo($email, $codigo),
                    'created_at' => now(),
                ]);

                return $codigo;
            }, 3);

            if ($codigo !== null) {
                try {
                    Mail::raw("Tu código de recuperación de SIRE-M es: {$codigo}.\n\nEs válido durante 5 minutos.", function ($mensaje) use ($email): void {
                        $mensaje->to($email)->subject('Código de recuperación de SIRE-M');
                    });
                } catch (TransportExceptionInterface $exception) {
                    report($exception);
                }
            }
        }

        return redirect()->route('password.reset')
            ->with('correo_recuperacion', $email)
            ->with('status', 'Si el correo está registrado y habilitado, recibirás un código válido durante 5 minutos.');
    }

    public function restablecer(Request $request): RedirectResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'codigo' => ['required', 'string', 'regex:/^[0-9]{6}$/D'],
            'password' => ['required', 'string', 'min:8', 'max:20', 'confirmed'],
        ]);
        $email = mb_strtolower($datos['email']);

        $actualizada = DB::transaction(function () use ($email, $datos): bool {
            $usuario = User::where('email', $email)->lockForUpdate()->first();
            if (! $usuario || $usuario->estado_registro !== 'aprobado' || $usuario->email_tipo === 'alumno') {
                return false;
            }

            $tabla = DB::table(config('auth.passwords.users.table'))->where('email', $email);
            $registro = $tabla->first();
            if (! $registro?->created_at || now()->gte(Carbon::parse($registro->created_at)->addMinutes(5))) {
                return false;
            }

            [$intentos, $firma] = array_pad(explode(':', $registro->token, 2), 2, '');
            if ($firma === '' || (int) $intentos >= 5) {
                return false;
            }

            if (! hash_equals($firma, $this->firmaCodigo($email, $datos['codigo']))) {
                $tabla->update(['token' => ((int) $intentos + 1).':'.$firma]);

                return false;
            }

            $usuario->password = $datos['password'];
            $usuario->debe_cambiar_password = false;
            $usuario->setRememberToken(Str::random(60));
            $usuario->save();
            $tabla->delete();

            return true;
        }, 3);

        if (! $actualizada) {
            throw ValidationException::withMessages(['codigo' => 'El código no es válido o ha caducado. Si necesitas otro, vuelve a solicitarlo.']);
        }

        return redirect()->route('login')->with('status', 'Contraseña actualizada.');
    }

    private function firmaCodigo(string $email, string $codigo): string
    {
        return hash_hmac('sha256', $email.':'.$codigo, config('app.key'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    private function credenciales(Request $request): array
    {
        $mensaje = 'Error, los datos ingresados no coinciden';
        $reglas = [
            'email' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:20'],
        ];

        return $request->validate($reglas, ['email.*' => $mensaje]);
    }

    private static function contieneSecuenciasNumericas(string $password): bool
    {
        if (preg_match('/([0-9])\1{3,}/', $password) === 1) {
            return true;
        }

        preg_match_all('/[0-9]+/', $password, $coincidencias);
        foreach ($coincidencias[0] as $secuencia) {
            $digitos = array_map('intval', str_split($secuencia));
            for ($indice = 0, $limite = count($digitos) - 3; $indice < $limite; $indice++) {
                $ascendente = true;
                $descendente = true;
                for ($offset = 1; $offset < 4; $offset++) {
                    $diferencia = $digitos[$indice + $offset] - $digitos[$indice + $offset - 1];
                    $ascendente = $ascendente && $diferencia === 1;
                    $descendente = $descendente && $diferencia === -1;
                }

                if ($ascendente || $descendente) {
                    return true;
                }
            }
        }

        return false;
    }
}
