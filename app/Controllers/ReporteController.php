<?php

namespace App\Controllers;

use App\Exceptions\BusinessRuleException;
use App\Http\Controllers\Controller;
use App\Models\CategoriaSolicitud;
use App\Models\Espacio;
use App\Models\Plantel;
use App\Models\User;
use App\Services\NotificacionesSirem;
use App\Services\CatalogoUbicaciones;
use App\Services\SolicitudService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ReporteController extends Controller
{
    public function __construct(protected SolicitudService $solicitudService) {}

    public function index(Request $request): View
    {
        $solicitudes = $request->user()->solicitudes()
            ->with(['espacio.edificio', 'categoria', 'ordenTrabajo.evidenciasCierre', 'solicitudPadre.ordenTrabajo.evidenciasCierre'])
            ->latest('id_solicitud')
            ->paginate(15);

        return view('reportes.mis-reportes', compact('solicitudes'));
    }

    public function crear(CatalogoUbicaciones $catalogo): View
    {
        $plantel = Plantel::where('nombre', Plantel::PRINCIPAL)->first();
        $edificios = $plantel?->edificios()->whereNull('baja_en')->orderBy('nombre')->get() ?? new \Illuminate\Database\Eloquent\Collection;
        $espaciosCatalogo = $catalogo->espacios($edificios)->where('seleccionable_reporte', true)->values();

        $momentoDelReporte = now('America/Mexico_City');

        return view('reportes.crear', [
            'momentoDelReporte' => $momentoDelReporte,
            'edificios' => $edificios,
            'espaciosCatalogo' => $espaciosCatalogo,
        ]);
    }

    public function bienes(Espacio $espacio): JsonResponse
    {
        $espacio->loadMissing('edificio.plantel');
        abort_unless($espacio->edificio?->plantel?->nombre === Plantel::PRINCIPAL && $espacio->edificio->baja_en === null, 404);

        return response()->json($espacio->bienes()->where('estado', '!=', 'baja')
            ->orderBy('nombre')->orderBy('codigo_inventario')
            ->get(['id', 'nombre', 'codigo_inventario', 'ubicacion_interna']));
    }

    public function guardar(Request $request, NotificacionesSirem $notificaciones, CatalogoUbicaciones $catalogo): RedirectResponse
    {
        $momentoDelReporte = now('America/Mexico_City');
        $datos = $request->validate([
            'id_edificio' => ['required', 'integer'],
            'id_espacio' => ['required', 'integer'],
            'bien' => ['sometimes', 'required', 'string', 'max:120'],
            'id_bien_espacio' => ['exclude_if:bien,__otro__', 'nullable', 'required_with:bien', 'integer'],
            'nombre_bien' => ['exclude_unless:bien,__otro__', 'required', 'string', 'max:120'],
            'numero_bien' => ['exclude_unless:bien,__otro__', 'nullable', 'string', 'max:60'],
            'descripcion_falla' => ['required', 'string', 'min:10', 'max:2000'],
            'evidencia' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $espacio = Espacio::with('edificio')->where('id_edificio', $datos['id_edificio'])
            ->whereHas('edificio', fn ($edificio) => $edificio->whereNull('baja_en'))
            ->whereHas('edificio.plantel', fn ($query) => $query->where('nombre', Plantel::PRINCIPAL))
            ->find($datos['id_espacio']);

        if (! $espacio) {
            throw ValidationException::withMessages(['id_espacio' => 'Selecciona un espacio que pertenezca a un edificio activo.']);
        }

        if (isset($datos['id_bien_espacio'])) {
            $bien = $espacio->bienes()->where('estado', '!=', 'baja')->find($datos['id_bien_espacio']);
            if (! $bien || (isset($datos['bien']) && $bien->nombre !== $datos['bien'])) {
                throw ValidationException::withMessages(['id_bien_espacio' => 'Selecciona un bien activo del espacio elegido.']);
            }
            $datos['bien_reportado'] = $bien->nombre.' · '.$bien->codigo_inventario;
        } elseif (isset($datos['nombre_bien'])) {
            $datos['bien_reportado'] = $datos['nombre_bien'].(isset($datos['numero_bien']) ? ' · '.$datos['numero_bien'] : '');
        }

        $datos['ubicacion_libre'] = $espacio->edificio->nombre.' · '.$catalogo->ruta($espacio);
        $datos['id_categoria'] = CategoriaSolicitud::firstOrCreate(['nombre_categoria' => CategoriaSolicitud::INMUEBLE])->getKey();
        $archivo = $request->file('evidencia');
        $datos['fecha_hallazgo'] = $momentoDelReporte->toDateTimeString();
        $datos['huella_reporte'] = hash('sha256', json_encode([
            $espacio->getKey(),
            $datos['id_bien_espacio'] ?? $datos['bien_reportado'] ?? null,
            (int) $datos['id_categoria'],
            $datos['descripcion_falla'],
            $momentoDelReporte->toDateString(),
            hash_file('sha256', $archivo->getPathname()),
        ], JSON_THROW_ON_ERROR));
        $datos['archivo_evidencia'] = $archivo;

        try {
            $solicitud = $this->solicitudService->crearSolicitud($datos, $request->user(), limitarReportesDiarios: true);
        } catch (BusinessRuleException $exception) {
            throw ValidationException::withMessages(['reporte' => $exception->getMessage()]);
        }

        $notificaciones->enviar(
            $notificaciones->coordinacion()->push($request->user()),
            'Nuevo reporte recibido',
            'Se registró el reporte #'.$solicitud->getKey().': '.mb_strimwidth($solicitud->descripcion_falla, 0, 180, '…'),
            fn (User $destinatario): string => $destinatario->isCoordinador()
                ? route('coordinacion.index', ['estado' => 'nuevas'])
                : route('reportes.index'),
            'reporte_nuevo'
        );

        return redirect()->route('reportes.index')->with('status', 'Reporte #'.$solicitud->getKey().' registrado.');
    }
}
