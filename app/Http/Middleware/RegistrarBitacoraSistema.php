<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\BitacoraSistema;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\UploadedFile;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RegistrarBitacoraSistema
{
    /**
     * Handle an incoming request.
     *
     * Automatically registers audit log entries in `bitacora_sistema` for successful
     * mutating requests (POST, PUT, PATCH, DELETE) or specifically monitored endpoints.
     *
     * @param  Closure(Request): (Response)  $next
     * @param  string|null  $accionPersonalizada  Optional override for the action name
     */
    public function handle(Request $request, Closure $next, ?string $accionPersonalizada = null): Response
    {
        $actor = $request->user();
        $response = $next($request);
        $actor ??= $request->user();

        // Only log successful responses for mutating actions, unless explicitly overridden
        if ($this->shouldLog($request, $response, $accionPersonalizada)) {
            $this->logActivity($request, $response, $accionPersonalizada, $actor);
        }

        return $response;
    }

    /**
     * Determine whether the current request and response should be audited.
     */
    protected function shouldLog(Request $request, Response $response, ?string $accionPersonalizada): bool
    {
        if ($accionPersonalizada !== null) {
            return true;
        }

        $method = strtoupper($request->method());
        $isMutating = in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true);

        return $isMutating && $response->getStatusCode() < 400;
    }

    /**
     * Persist the audit log record in bitacora_sistema.
     */
    protected function logActivity(Request $request, Response $response, ?string $accionPersonalizada, ?User $actor): void
    {
        try {
            $routeName = $request->route()?->getName();
            $method = strtoupper($request->method());
            $path = $request->path();

            $accion = $accionPersonalizada ?? ($routeName ?: "{$method} /{$path}");

            // Filter out sensitive parameters such as passwords and tokens
            $sanitizedInputs = $this->sanitizarEntradas($request->all());

            $descripcionData = [
                'metodo' => $method,
                'ruta' => $path,
                'ip' => $request->ip(),
                'status_code' => $response->getStatusCode(),
                'perfil' => $actor?->email_tipo,
                'parametros' => $sanitizedInputs,
            ];

            BitacoraSistema::create([
                'id_usuario' => $actor?->id,
                'accion' => mb_substr($accion, 0, 255),
                'descripcion' => json_encode($descripcionData, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE),
                'fecha' => now(),
            ]);
        } catch (Throwable $e) {
            // Fault tolerance: Never let an audit logging issue interrupt user flow
            Log::warning('Error registrando auditoría en bitacora_sistema: '.$e->getMessage(), [
                'exception' => $e,
            ]);
        }
    }

    /** @param array<string, mixed> $entradas
     *  @return array<string, mixed>
     */
    private function sanitizarEntradas(array $entradas): array
    {
        $limpias = [];

        foreach ($entradas as $campo => $valor) {
            if (preg_match('/password|token|otp|secret/i', (string) $campo)
                || in_array(strtolower((string) $campo), ['codigo', 'code', 'codigo_verificacion', 'codigo_recuperacion'], true)) {
                continue;
            }

            if ($valor instanceof UploadedFile) {
                $limpias[$campo] = '[archivo adjunto]';
            } elseif (is_array($valor)) {
                $limpias[$campo] = $this->sanitizarEntradas($valor);
            } elseif (is_scalar($valor) || $valor === null) {
                $limpias[$campo] = $valor;
            }
        }

        return $limpias;
    }
}
