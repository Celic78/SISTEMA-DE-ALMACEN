<?php

namespace Tests\Feature;

use App\Models\BienEspacio;
use App\Models\Edificio;
use App\Models\Espacio;
use App\Models\Plantel;
use App\Models\Rol;
use App\Models\User;
use App\Services\CatalogoUbicaciones;
use Database\Seeders\CatalogoNuevaEscuelaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogoUptexTest extends TestCase
{
    use RefreshDatabase;

    public function test_catalogo_conserva_cantidades_por_planta_y_referencias_sin_inventar_unidades(): void
    {
        $this->seed(CatalogoNuevaEscuelaSeeder::class);
        $this->assertEqualsCanonicalizing(['Docencia 1', 'Docencia 2', 'Rectoría', 'Laboratorios y Talleres'], Edificio::whereNull('baja_en')->where('es_area_externa', false)->pluck('nombre')->all());
        $this->assertEqualsCanonicalizing(['Cafetería', 'Papelería', 'Taller de música'], Edificio::where('es_area_externa', true)->pluck('nombre')->all());
        $this->assertDatabaseCount('bienes_espacio', 574);
        $this->assertSame(5, Espacio::where('tipo_espacio', 'Laboratorio')->where('referencia_bienes', 'like', '%"Mesas dobles":18%')->count());
        $this->assertSame(5, Espacio::where('tipo_espacio', 'Laboratorio')->where('referencia_bienes', 'like', '%"Mesas dobles":20%')->count());
        $this->assertFalse(Espacio::where('tipo_espacio', 'Laboratorio')->where('referencia_bienes', 'like', '%computadora%')->exists());
        $laboratorio = Espacio::where('nombre_espacio', 'Laboratorio de cómputo 1')->firstOrFail();
        $this->assertTrue($laboratorio->bienes()->exists());
        $this->assertFalse(app(CatalogoUbicaciones::class)->bienesReportables($laboratorio)->where('tipo', '!=', 'Mobiliario')->exists());
        $this->assertNull(Espacio::where('nombre_espacio', 'Laboratorio de Impresión 3D')->firstOrFail()->referencia_bienes);
        $this->assertSame(37, Espacio::where('tipo_espacio', 'Aula')->where('referencia_bienes', 'like', '%"Sillas de estudiantes":36%')->count());
        $this->assertSame(574, BienEspacio::distinct()->count('codigo_inventario'));
        $docencia = Edificio::where('nombre', 'Docencia 1')->firstOrFail();
        foreach (['Planta baja' => [8, 2, 147, 15, 7], 'Planta alta' => [6, 10, 138, 72, 6]] as $piso => $cantidades) {
            $ids = $docencia->espacios()->where('piso', $piso)->pluck('id_espacio');
            $esperado = array_combine(['Televisor', 'Proyector', 'Casillero', 'Lámpara', 'Cámara'], $cantidades);
            foreach ($esperado + ['Sanitario individual' => 12, 'Banca de pasillo' => 11] as $nombre => $cantidad) {
                $this->assertSame($cantidad, BienEspacio::whereIn('id_espacio', $ids)->where('nombre', 'like', $nombre.'%')->count(), $piso.' '.$nombre);
            }
        }
        $this->assertSame(0, Espacio::where('referencia_bienes', 'like', '%26 mesas%')->count());
        $this->assertSame(0, BienEspacio::where('nombre', 'like', 'Silla para alumno%')->count());
        $this->assertSame(0, Espacio::where('referencia_bienes', 'like', '%luminarias%')->count());
        $this->assertSame(['Mesas' => 15, 'Sillas' => 60], Espacio::where('nombre_espacio', 'Cafetería')->firstOrFail()->cantidadesMobiliario());
        $this->assertSame(['Mesas' => 6, 'Sillas' => 12], Espacio::where('nombre_espacio', 'Taller de música')->firstOrFail()->cantidadesMobiliario());
    }

    public function test_repetir_carga_conserva_altas_manuales_y_espacios_anteriores(): void
    {
        $plantel = Plantel::firstOrCreate(['nombre' => Plantel::PRINCIPAL], ['direccion' => 'Prueba']);
        $anterior = $plantel->edificios()->firstOrCreate(['nombre' => 'Edificio 1']);
        $this->seed(CatalogoNuevaEscuelaSeeder::class);
        $this->assertNotNull($anterior->refresh()->baja_en);
        $lab = Espacio::where('nombre_espacio', 'Laboratorio de Robótica')->firstOrFail();
        $bien = $lab->bienes()->create(['nombre' => 'Equipo adicional de prueba', 'codigo_inventario' => 'E09-X999-BIE-01', 'tipo' => 'Equipo', 'ubicacion_interna' => 'Prueba', 'estado' => 'en_reparacion']);
        $total = Espacio::count();
        $this->seed(CatalogoNuevaEscuelaSeeder::class);
        $this->assertSame($total, Espacio::count());
        $this->assertDatabaseCount('bienes_espacio', 575);
        $this->assertSame('en_reparacion', $bien->refresh()->estado);
    }

    public function test_las_vistas_separan_edificios_y_areas_externas(): void
    {
        $this->withoutVite();
        $this->seed(CatalogoNuevaEscuelaSeeder::class);
        config(['auth.correo_coordinadora' => 'catalogo@example.test']);
        $usuario = User::factory()->create(['email' => 'catalogo@example.test', 'email_tipo' => 'coordinador', 'estado_registro' => 'aprobado', 'debe_cambiar_password' => false]);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre_rol' => 'Coordinador']));
        $this->actingAs($usuario);
        foreach (['/reportes/crear', '/coordinacion/ubicaciones', '/coordinacion/reportes-incidencias'] as $url) {
            $this->get($url)->assertOk()->assertSee('optgroup label="Edificios"', false)->assertSee('optgroup label="Áreas externas"', false)->assertSee('Papelería')->assertSee('Docencia 1');
        }
        $this->get('/reportes/crear')->assertOk()->assertSee('Silla del docente')
            ->assertDontSee('data-reference')->assertDontSee('data-space-reference')
            ->assertDontSee('Mobiliario estimado')->assertDontSee('Mesas dobles')
            ->assertDontSee('Equipo audiovisual')->assertDontSee('televisores')->assertDontSee('proyector')->assertDontSee('luminarias');
        $aula = Espacio::where('tipo_espacio', 'Aula')->firstOrFail();
        $this->get(route('coordinacion.bienes.index', $aula))->assertOk()
            ->assertSeeInOrder(['Mesas dobles', '18', 'Sillas de estudiantes', '36', 'Escritorio docente', '1', 'Silla docente', '1']);
        $grupo = Espacio::where('nombre_espacio', 'Aulas de planta baja')->firstOrFail();
        $lista = route('coordinacion.bienes.index', $grupo);
        $alta = route('coordinacion.bienes.store', $grupo);
        $datos = ['nombre' => 'Mesa de trabajo', 'ubicacion_interna' => 'Fila 1', 'estado' => 'bueno'];
        $this->post($alta, $datos + ['tipo' => 'Equipo'])->assertSessionHasErrors('tipo');
        $this->post($alta, $datos + ['tipo' => 'Mobiliario'])->assertSessionHasNoErrors()->assertRedirect($lista);
        $this->get($lista)->assertOk()->assertSee('Mesa de trabajo')->assertDontSee('Televisor')->assertDontSee('Proyector');
    }

    public function test_el_aula_conserva_su_ruta_y_solo_comparte_bienes_de_su_grupo_activo(): void
    {
        $this->seed(CatalogoNuevaEscuelaSeeder::class);
        $catalogo = app(CatalogoUbicaciones::class);
        $edificios = Edificio::where('nombre', 'Docencia 1')->get();
        $espacios = $catalogo->espacios($edificios);
        $grupo = $espacios->firstWhere('nombre_espacio', 'Aulas de planta baja');
        $this->assertFalse($grupo->seleccionable_reporte);
        $aula = $grupo->hijos()->where('nombre_espacio', 'Aula 3')->firstOrFail();
        $this->assertSame('Planta baja · Aula 3', $catalogo->ruta($aula));
        $this->assertSame(0, $catalogo->bienesReportables($aula)->count());
        $proyector = $grupo->bienes()->where('nombre', 'Proyector 01')->firstOrFail();
        $otraPlanta = $espacios->firstWhere('nombre_espacio', 'Aulas de planta alta')->hijos()->firstOrFail();
        $this->assertNull($catalogo->bienesReportables($otraPlanta)->find($proyector->id));
        $this->assertNull($catalogo->bienesReportables($aula)->find($proyector->id));
        $proyector->update(['estado' => 'baja']);
        $this->assertNull($catalogo->bienesReportables($aula)->find($proyector->id));
    }

    public function test_docencia_uno_actualiza_aulas_sin_cambiar_identificadores_ni_duplicarlas(): void
    {
        $this->seed(CatalogoNuevaEscuelaSeeder::class);
        $aulas = Edificio::where('nombre', 'Docencia 1')->firstOrFail()->espacios()
            ->where('tipo_espacio', 'Aula')->orderBy('id_espacio')->get();
        $this->assertCount(27, $aulas);
        $original = $aulas->pluck('nombre_espacio', 'id_espacio')->all();
        $this->assertSame(array_map(fn (int $n): string => 'Aula '.$n, range(1, 27)), array_values($original));
        $this->assertCount(10, $aulas->where('piso', 'Planta baja'));
        foreach ($aulas->where('piso', 'Planta alta')->values() as $indice => $aula) {
            $aula->update(['nombre_espacio' => 'Aula '.($indice + 1)]);
        }
        $this->seed(CatalogoNuevaEscuelaSeeder::class);
        $this->seed(CatalogoNuevaEscuelaSeeder::class);
        $this->assertSame($original, Espacio::where('id_edificio', $aulas->first()->id_edificio)
            ->where('tipo_espacio', 'Aula')->orderBy('id_espacio')->pluck('nombre_espacio', 'id_espacio')->all());
    }
}
