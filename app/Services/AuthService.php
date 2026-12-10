<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\InvalidInstitutionalEmailException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * Account type is assigned by an administrator, never inferred from the email domain.
     * Student accounts are intentionally excluded from application access.
     *
     * @var array<string, string>
     */
    protected array $mapeoRolATipo = [
        'personal' => 'personal',
        'intendente' => 'personal',
        'intendencia' => 'personal',
        'jardinero' => 'personal',
        'jardinería' => 'personal',
        'jardineria' => 'personal',
        'profesor' => 'profesor',
        'docente' => 'profesor',
        'coordinador' => 'coordinador',
        'coordinación' => 'coordinador',
        'coordinacion' => 'coordinador',
        'administrador' => 'coordinador',
        'admin' => 'coordinador',
        'tecnico' => 'tecnico',
        'técnico' => 'tecnico',
        'cuadrilla' => 'tecnico',
        'almacen' => 'almacen',
        'almacén' => 'almacen',
        'almacenista' => 'almacen',
    ];

    /**
     * This legacy method now checks the account that was pre-registered by the coordinator.
     * Email syntax and domain do not determine a person's role.
     *
     * @throws InvalidInstitutionalEmailException
     */
    public function validarCoincidenciaCorreoRol(string $email, string $rolSeleccionado): bool
    {
        $tipoEsperado = $this->normalizarRolATipo($rolSeleccionado);
        $tipoCuenta = $this->obtenerTipoCuentaDesdeEmail($email);

        if ($tipoEsperado === null || $tipoCuenta !== $tipoEsperado) {
            throw new InvalidInstitutionalEmailException('El correo no está precargado para ese perfil.');
        }

        return true;
    }

    /**
     * @return array{user: User, redirect_url: string, rol_activo: string}
     * @throws BusinessRuleException
     */
    public function autenticar(string $email, string $password, ?string $rolSeleccionado = null): array
    {
        $user = User::where('email', mb_strtolower(trim($email)))->first();

        if ($user === null || ! Hash::check($password, (string) $user->password)) {
            throw new BusinessRuleException('Credenciales inválidas. Compruebe su contraseña.', 401);
        }

        if ($user->tieneAccesoPrivilegiadoRestringido()) {
            throw new BusinessRuleException('Tu cuenta está desactivada. Comunícate con Coordinación.', 403);
        }

        if (($user->estado_registro ?? 'aprobado') !== 'aprobado') {
            throw new BusinessRuleException('La cuenta todavía no tiene acceso autorizado.', 403);
        }

        $tipo = mb_strtolower((string) $user->email_tipo);
        $tipoEsperado = $rolSeleccionado === null ? $tipo : $this->normalizarRolATipo($rolSeleccionado);
        if ($tipo === 'alumno' || ! in_array($tipo, ['personal', 'profesor', 'coordinador', 'tecnico', 'almacen'], true)
            || $tipo !== $tipoEsperado || ! $user->hasRol(ucfirst($tipo))) {
            throw new InvalidInstitutionalEmailException('El correo no corresponde a una cuenta de personal autorizada.');
        }

        return [
            'user' => $user,
            'redirect_url' => $this->determinarRutaDestino($user, $tipo),
            'rol_activo' => $tipo,
        ];
    }

    public function determinarRutaDestino(User $user, ?string $rolActivo = null): string
    {
        $tipo = mb_strtolower((string) $user->email_tipo);

        return match ($tipo) {
            'coordinador' => route('coordinacion.index', [], false),
            'tecnico' => route('cuadrillas.index', [], false),
            'almacen' => route('almacen.index', [], false),
            default => route('reportes.index', [], false),
        };
    }

    public function puedeUsarCuenta(User $user): bool
    {
        $tipo = mb_strtolower((string) $user->email_tipo);

        return ($user->estado_registro ?? 'aprobado') === 'aprobado'
            && in_array($tipo, ['personal', 'profesor', 'coordinador', 'tecnico', 'almacen'], true)
            && $user->hasRol(ucfirst($tipo));
    }

    /** Return the account type of a registered user, without inspecting the email domain. */
    public function obtenerTipoCuentaDesdeEmail(string $email): ?string
    {
        $tipo = User::where('email', mb_strtolower(trim($email)))->value('email_tipo');
        $tipo = is_string($tipo) ? mb_strtolower($tipo) : null;

        return in_array($tipo, ['personal', 'profesor', 'coordinador', 'tecnico', 'almacen'], true)
            ? $tipo
            : null;
    }

    protected function normalizarRolATipo(string $rol): ?string
    {
        return $this->mapeoRolATipo[mb_strtolower(trim($rol))] ?? null;
    }
}
