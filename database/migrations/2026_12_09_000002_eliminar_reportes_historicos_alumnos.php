<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        $alumnoIds = DB::table('users')->where('email_tipo', 'alumno')->pluck('id')->map(fn ($id): int => (int) $id)->all();
        if ($alumnoIds === []) {
            return;
        }

        $solicitudes = DB::table('solicitudes')->whereIn('id_usuario', $alumnoIds)->get(['id_solicitud', 'evidencia_url']);
        $solicitudIds = $solicitudes->pluck('id_solicitud')->map(fn ($id): int => (int) $id)->all();
        if ($solicitudIds === []) {
            return;
        }

        $ordenIds = DB::table('ordenes_trabajo')->whereIn('id_solicitud', $solicitudIds)
            ->pluck('id_orden')->map(fn ($id): int => (int) $id)->all();

        $archivos = $solicitudes->pluck('evidencia_url')->all();
        if ($ordenIds !== []) {
            $archivos = array_merge($archivos, DB::table('evidencias_cierre')
                ->whereIn('id_orden', $ordenIds)->pluck('url_archivo')->all());
        }

        $bitacoraIds = [];
        DB::table('bitacora_sistema')->orderBy('id_bitacora')->chunkById(500, function ($registros) use (&$bitacoraIds, $alumnoIds, $solicitudIds, $ordenIds, &$archivos): void {
            foreach ($registros as $registro) {
                $datos = json_decode((string) $registro->descripcion, true);
                $datos = is_array($datos) ? $datos : [];
                $idSolicitud = (int) ($datos['id_solicitud'] ?? 0);
                $idSolicitudPadre = (int) ($datos['id_solicitud_padre'] ?? 0);
                $idOrden = (int) ($datos['id_orden'] ?? 0);
                $idsDuplicadas = array_map('intval', is_array($datos['ids_duplicadas'] ?? null) ? $datos['ids_duplicadas'] : []);

                $esRegistroDeReporteDelAlumno = $registro->accion === 'SOLICITUD_CREADA'
                    && in_array((int) $registro->id_usuario, $alumnoIds, true);
                $referenciaSolicitudEliminada = in_array($idSolicitud, $solicitudIds, true)
                    || in_array($idSolicitudPadre, $solicitudIds, true)
                    || array_intersect($idsDuplicadas, $solicitudIds) !== [];
                $referenciaOrdenEliminada = in_array($idOrden, $ordenIds, true);

                if ($referenciaOrdenEliminada || $referenciaSolicitudEliminada || $esRegistroDeReporteDelAlumno) {
                    $bitacoraIds[] = (int) $registro->id_bitacora;
                    if ($referenciaOrdenEliminada || $referenciaSolicitudEliminada) {
                        $archivos[] = $datos['evidencia_url'] ?? null;
                    }
                }
            }
        }, 'id_bitacora');

        $rutas = collect($archivos)->map(fn ($referencia): ?string => $this->rutaEvidencia($referencia))
            ->filter()->unique()->values()->all();

        DB::transaction(function () use ($bitacoraIds, $solicitudIds): void {
            foreach (array_chunk($bitacoraIds, 500) as $ids) {
                DB::table('bitacora_sistema')->whereIn('id_bitacora', $ids)->delete();
            }

            // Related work orders, approval history, close-out reports and evidence rows
            // cascade from solicitudes. Duplicate links from staff reports are set NULL.
            DB::table('solicitudes')->whereIn('id_solicitud', $solicitudIds)->delete();
        }, 3);

        $disco = Storage::disk('local');
        foreach ($rutas as $ruta) {
            $disco->delete($ruta);
        }
    }

    private function rutaEvidencia(mixed $referencia): ?string
    {
        $ruta = parse_url(is_string($referencia) ? $referencia : '', PHP_URL_PATH);
        if (! is_string($ruta) || ! preg_match('~^/(?:storage/)?(evidencias/(?:[a-z0-9_-]+/)*[a-z0-9_-]+\.[a-z0-9]+)$~iD', $ruta, $partes)) {
            return null;
        }

        return $partes[1];
    }

    public function down(): void
    {
        // Deleting historical student reports and their evidence cannot be reversed.
    }
};
