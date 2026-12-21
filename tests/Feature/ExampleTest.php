<?php

namespace Tests\Feature;

use App\Models\BitacoraSistema;
use App\Models\CategoriaSolicitud;
use App\Models\Edificio;
use App\Models\Espacio;
use App\Models\Material;
use App\Models\MatrizPrioridad;
use App\Models\MovimientoMaterial;
use App\Models\OrdenTrabajo;
use App\Models\Plantel;
use App\Models\Rol;
use App\Models\SeccionAlmacen;
use App\Models\Solicitud;
use App\Models\User;
use App\Services\CoordinacionService;
use App\Services\SolicitudService;
use Database\Seeders\InventarioDemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_can_replace_their_own_private_profile_photo(): void
    {
        Storage::fake('local');
        $tecnico = User::factory()->create(['email_tipo' => 'tecnico']);
        $alumna = User::factory()->create(['email_tipo' => 'alumno']);
        $foto = route('perfil.foto');
        $actualizar = route('perfil.foto.actualizar');

        $this->get($foto)->assertRedirect(route('login'));
        $this->actingAs($tecnico)->get(route('perfil.show'))->assertOk()
            ->assertSee('workspace-role-label', false)->assertSee('workspace-avatar', false)
            ->assertSee('Guardar foto');
        $this->post($actualizar, ['foto_perfil' => UploadedFile::fake()->create('archivo.pdf')])
            ->assertSessionHasErrors('foto_perfil');

        $this->post($actualizar, ['foto_perfil' => UploadedFile::fake()->image('perfil.png')])
            ->assertRedirect(route('perfil.show'));
        $primeraFoto = $tecnico->refresh()->foto_perfil;
        Storage::disk('local')->assertExists($primeraFoto);
        $this->get($foto)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get(route('perfil.show'))->assertOk()->assertSee($foto);

        $this->post($actualizar, ['foto_perfil' => UploadedFile::fake()->image('otra.png')])
            ->assertRedirect(route('perfil.show'));
        Storage::disk('local')->assertMissing($primeraFoto);
        Storage::disk('local')->assertExists($tecnico->refresh()->foto_perfil);
        $this->actingAs($alumna)->get($foto)->assertNotFound();
    }

    public function test_warehouse_records_replacements_loans_and_returns(): void
    {
        $this->freezeSecond();
        $this->seed(InventarioDemoSeeder::class);
        $almacenista = User::factory()->create(['email_tipo' => 'almacen']);
        $mueble = Material::where('codigo_qr_barras', 'DEMO-MOBILIARIO-1')->sole();
        $herramienta = Material::where('codigo_qr_barras', 'DEMO-HERRAMIENTAS-1')->sole();
        $salidas = route('almacen.movimientos', ['tipo' => 'salida']);

        $this->actingAs($almacenista)->get(route('almacen.index', ['categoria' => 'mobiliario']))
            ->assertOk()->assertSee('Reposición');
        $this->get(route('almacen.index', ['categoria' => 'herramientas']))
            ->assertOk()->assertSee('Préstamos');
        $this->get(route('almacen.material.operacion', ['material' => $mueble, 'tipo' => 'salida']))
            ->assertOk()->assertSee('Reposición')->assertDontSee('name="prestado_a"', false);
        $this->get(route('almacen.material.operacion', ['material' => $herramienta, 'tipo' => 'salida']))
            ->assertOk()->assertSee('name="prestado_a"', false);

        $mueble->existencia()->update(['cantidad_reservada' => 12]);
        $this->post(route('almacen.material.salida', $mueble), ['cantidad' => 3, 'motivo' => 'Cambio de sillas'])
            ->assertSessionHasErrors('cantidad');
        $this->assertDatabaseCount('movimientos_material', 0);
        $this->post(route('almacen.material.salida', $mueble), ['cantidad' => 2, 'motivo' => 'Cambio de sillas'])
            ->assertRedirect($salidas);
        $this->assertDatabaseHas('existencias', ['id_material' => $mueble->id_material, 'cantidad_disponible' => 12, 'cantidad_reservada' => 12]);

        $this->post(route('almacen.material.salida', $herramienta), ['cantidad' => 1, 'motivo' => 'Reparar una puerta'])
            ->assertSessionHasErrors('prestado_a');
        $this->post(route('almacen.material.salida', $herramienta), [
            'cantidad' => 1, 'motivo' => 'Reparar una puerta', 'prestado_a' => 'Pablo Cruz',
        ])->assertRedirect($salidas);
        $this->assertDatabaseHas('existencias', ['id_material' => $herramienta->id_material, 'cantidad_disponible' => 7]);
        $this->get($salidas)->assertOk()->assertSee('Salida')->assertSee('Cambio de sillas')
            ->assertSee('Reparar una puerta')->assertSee('Pablo Cruz')
            ->assertSeeInOrder(['<th scope="col">Registró</th>', '<th scope="col">Devolución</th>'], false)
            ->assertSee('class="warehouse-return-menu"', false)
            ->assertSeeInOrder(['Registrar devolución', 'Sí devolvió', 'No devolvió']);

        $prestamo = MovimientoMaterial::where('clase_salida', 'prestamo')->sole();
        $devolver = route('almacen.movimientos.devolver', $prestamo);
        $noDevuelto = route('almacen.movimientos.no-devuelto', $prestamo);
        $this->get(route('almacen.movimientos', ['tipo' => 'prestamos']))->assertOk()
            ->assertSee('No devolvió')->assertDontSee('Cambio de sillas');
        $coordinador = User::factory()->create(['email_tipo' => 'coordinador', 'email' => User::CORREO_COORDINADORA]);
        $historial = route('coordinacion.movimientos');
        $this->actingAs($coordinador)->get($historial)->assertOk()
            ->assertSee('Cambio de sillas')->assertSee('Pablo Cruz')->assertSee('Pendiente')
            ->assertDontSee('Registrar devolución')->assertDontSee('Registrar entrada en inventario')
            ->assertDontSee('Despachar requisiciones')->assertSee('name="tipo"', false);
        $this->post($devolver)->assertForbidden();
        $this->post($noDevuelto)->assertForbidden();
        $this->post(route('almacen.material.salida', $mueble), ['cantidad' => 1, 'motivo' => 'Sin permiso'])->assertForbidden();
        $this->post(route('almacen.entrada', $mueble), ['cantidad' => 1, 'motivo' => 'Sin permiso'])->assertForbidden();

        $this->actingAs($almacenista);
        $this->post($noDevuelto)->assertRedirect($salidas);
        $this->assertDatabaseHas('movimientos_material', [
            'id_movimiento' => $prestamo->id_movimiento,
            'no_devuelto_en' => now()->toDateTimeString(),
            'devuelto_en' => null,
        ]);
        $this->assertDatabaseHas('existencias', ['id_material' => $herramienta->id_material, 'cantidad_disponible' => 7]);
        $this->assertDatabaseCount('movimientos_material', 2);
        $this->post($noDevuelto)->assertSessionHasErrors('prestamo');
        $this->actingAs($coordinador)->get($historial)->assertOk()->assertSee('No devolvió')
            ->assertDontSee($noDevuelto);
        $this->actingAs($almacenista);
        $this->post($devolver)->assertRedirect($salidas);
        $this->assertDatabaseHas('movimientos_material', [
            'id_movimiento' => $prestamo->id_movimiento, 'devuelto_en' => now()->toDateTimeString(),
        ]);
        $this->get($salidas)->assertOk()->assertDontSee('Registrar devolución');
        $this->get(route('almacen.movimientos', ['tipo' => 'entrada']))->assertOk()->assertSee('Devolución del préstamo');
        $this->post($devolver)->assertSessionHasErrors('prestamo');
        $this->assertDatabaseHas('existencias', ['id_material' => $herramienta->id_material, 'cantidad_disponible' => 8]);
        $this->assertDatabaseCount('movimientos_material', 3);
        $this->actingAs($coordinador)->get($historial.'?tipo=salida')->assertOk()
            ->assertDontSee('Devolución del préstamo')
            ->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 2);
    }

    public function test_coordinator_can_search_and_record_material_entries_and_exits(): void
    {
        $this->seed(InventarioDemoSeeder::class);
        $coordinadora = User::factory()->create(['email_tipo' => 'coordinador', 'email' => User::CORREO_COORDINADORA]);
        $alumna = User::factory()->create(['email_tipo' => 'alumno']);
        $inventario = route('coordinacion.inventario');
        $historial = route('coordinacion.movimientos');
        $seccion = SeccionAlmacen::where('nombre_seccion', 'Insumos')->firstOrFail();

        $this->actingAs($alumna)->get($inventario)->assertForbidden();
        $this->post(route('coordinacion.material.store'))->assertForbidden();
        $this->actingAs($coordinadora)->from($inventario)->post(route('coordinacion.material.store'), [
            'nombre_material' => 'Cinta azul de prueba',
            'id_seccion' => $seccion->getKey(),
            'unidad_medida' => 'rollo',
        ])->assertRedirect($inventario);
        $material = Material::where('nombre_material', 'Cinta azul de prueba')->sole();
        $this->get($inventario.'?buscar=prueba+azúl+cimta')->assertOk()
            ->assertSee('Buscar material')->assertSee('Registrar entrada')->assertSee('Registrar salida')
            ->assertViewHas('materiales', fn ($materiales): bool => $materiales->total() === 1);

        $entrada = route('coordinacion.material.entrada', $material);
        $salida = route('coordinacion.material.salida', $material);
        $this->get(route('coordinacion.material.operacion', ['material' => $material, 'tipo' => 'entrada']))
            ->assertOk()->assertSee($entrada);
        $this->get(route('coordinacion.material.operacion', ['material' => $material, 'tipo' => 'salida']))
            ->assertOk()->assertSee($salida);
        $this->post($entrada, ['cantidad' => 5, 'motivo' => 'Compra de coordinación'])
            ->assertRedirect($historial.'?tipo=entrada');
        $this->post($salida, ['cantidad' => 6, 'motivo' => 'Salida excesiva'])
            ->assertSessionHasErrors('cantidad');
        $this->post($salida, ['cantidad' => 2, 'motivo' => 'Entrega de coordinación'])
            ->assertRedirect($historial.'?tipo=salida');

        $this->assertDatabaseHas('existencias', ['id_material' => $material->getKey(), 'cantidad_disponible' => 3]);
        foreach (['entrada', 'salida'] as $tipo) {
            $this->assertDatabaseHas('movimientos_material', [
                'id_material' => $material->getKey(),
                'tipo_movimiento' => $tipo,
                'id_usuario_almacen' => $coordinadora->getKey(),
            ]);
        }
        $this->get($historial.'?tipo=entrada&buscar=prueba+azúl+cimta')->assertOk()
            ->assertSee('Compra de coordinación')->assertDontSee('Entrega de coordinación');
        $this->get($historial.'?buscar=material+inexistente')->assertOk()
            ->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 0);
    }

    public function test_warehouse_categories_offer_inventory_actions_and_private_profile(): void
    {
        $this->seed(InventarioDemoSeeder::class);
        $almacenista = User::factory()->create(['email_tipo' => 'almacen']);
        $this->actingAs($almacenista);

        foreach (SeccionAlmacen::CATEGORIAS as $clave => $categoria) {
            $url = route('almacen.index', ['categoria' => $clave]);
            $this->get($url)->assertOk()->assertSee($categoria['etiqueta'])
                ->assertSee('Agregar material')->assertSee('Eliminar material')
                ->assertSee('<nav aria-label="Módulos">', false)
                ->assertDontSee('Cerrar menú')
                ->assertDontSee('warehouse-sidebar', false)
                ->assertDontSee('Papelería')
                ->assertDontSee($almacenista->email)
                ->assertViewHas('materiales', fn ($materiales): bool => $materiales->total() === 5
                    && $materiales->every(fn (Material $material): bool => $material->seccion->nombre_seccion === $categoria['nombre']));
        }

        $insumos = route('almacen.index', ['categoria' => 'insumos']);
        $this->from($insumos)->post(route('almacen.material.store'), [
            'nombre_material' => 'Cuaderno de prueba',
            'id_seccion' => SeccionAlmacen::where('nombre_seccion', 'Insumos')->value('id_seccion'),
            'unidad_medida' => 'pieza',
        ])->assertRedirect($insumos)->assertSessionHasNoErrors();
        $nuevo = Material::where('nombre_material', 'Cuaderno de prueba')->sole();
        $this->get($insumos)->assertOk()->assertSee($nuevo->nombre_material);
        $this->from($insumos)->delete(route('almacen.material.destroy', $nuevo))->assertRedirect($insumos)->assertSessionHasNoErrors();
        $this->assertModelMissing($nuevo);

        $conStock = Material::where('codigo_qr_barras', 'DEMO-INSUMOS-1')->sole();
        $this->delete(route('almacen.material.destroy', $conStock))->assertSessionHasErrors('material');
        $this->assertModelExists($conStock);
        $this->get(route('almacen.index', ['categoria' => 'insumos', 'stock' => 'disponible']))
            ->assertOk()->assertSee('Categorías de inventario')->assertSee('Por encima del mínimo')
            ->assertViewHas('materiales', fn ($materiales): bool => $materiales->every(fn (Material $material): bool => $material->seccion->nombre_seccion === 'Insumos'
                && $material->existencia->cantidad_disponible > $material->existencia->stock_minimo));
        $this->get(route('almacen.requisiciones'))->assertOk();
        $this->get(route('perfil.show'))->assertOk()->assertSee($almacenista->email)->assertSee('Almacén');
    }

    public function test_the_application_shows_the_public_portal_before_login(): void
    {
        $this->get(route('home'))->assertOk()->assertSee('SIRE-M')->assertSee('Sistema de Reportes Escolares y Mantenimiento')->assertSee('Avisos de mantenimiento')
            ->assertSee(route('servicios'))
            ->assertDontSee('Reporte de fallas');
        $this->get(route('servicios'))->assertOk()->assertSee('Mantenimiento de inmuebles')->assertSee('Pasillos, accesos y áreas comunes')->assertDontSee('Mantenimiento Eléctrico y Electrónico');
        $this->get(route('reportes.create'))->assertRedirect(route('login'));
        $this->get(route('reportes.estado'))->assertRedirect(route('login'));
    }

    public function test_registration_rejects_a_role_submitted_by_the_client(): void
    {
        $this->from(route('register'))->post(route('register.store'), [
            'nombres' => 'Ana', 'apellido_paterno' => 'Torres', 'apellido_materno' => 'Reyes',
            'email' => '9000002@alumno.uptex.edu.mx',
            'rol' => 'profesor',
            'password' => 'MantrescPrueba123!',
            'password_confirmation' => 'MantrescPrueba123!',
        ])->assertSessionHasErrors('rol');

        $this->assertDatabaseMissing('users', ['email' => '9000002@alumno.uptex.edu.mx']);
    }

    public function test_public_registration_accepts_only_thirty_requests_per_mexico_city_day(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $ahora = now('America/Mexico_City')->setDate(2026, 12, 7)->setTime(23, 59);
        $this->travelTo($ahora);
        $datos = [
            'nombres' => 'Ana', 'apellido_paterno' => 'Torres', 'apellido_materno' => 'Reyes',
            'password' => 'AccesoSeguro43!', 'password_confirmation' => 'AccesoSeguro43!',
        ];

        for ($indice = 0; $indice < 30; $indice++) {
            $email = (7000000 + $indice).'@alumno.uptex.edu.mx';
            $this->post(route('register.store'), $datos + ['email' => $email])->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));
        }

        User::where('email', '7000000@alumno.uptex.edu.mx')->update(['estado_registro' => 'aprobado']);
        $siguiente = $datos + ['email' => '7000030@alumno.uptex.edu.mx'];
        $this->post(route('register.store'), $siguiente)->assertSessionHasErrors([
            'email' => 'Se alcanzó el límite diario de 30 solicitudes de cuenta. Intenta mañana.',
        ]);
        $this->assertDatabaseCount('users', 30);

        $this->travelTo($ahora->copy()->addMinute());
        $this->post(route('register.store'), $siguiente)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cupos_diarios_registro', ['fecha' => '2026-12-07', 'solicitudes' => 30]);
        $this->assertDatabaseHas('cupos_diarios_registro', ['fecha' => '2026-12-08', 'solicitudes' => 1]);
    }

    public function test_coordinator_can_create_an_approved_student_account_with_temporary_password(): void
    {
        $this->seed();
        $coordinadora = User::where('email', User::CORREO_COORDINADORA)->firstOrFail();
        $alumno = User::where('email_tipo', 'alumno')->firstOrFail();
        $datos = [
            'name' => 'Alicia Pérez', 'email' => '7123456@alumno.uptex.edu.mx',
            'rol' => 'alumno', 'password' => 'Temporal43!',
        ];

        $this->actingAs($alumno)->post(route('coordinacion.personal.store'), $datos)->assertForbidden();
        $this->actingAs($coordinadora)->get(route('coordinacion.registros'))->assertOk()
            ->assertSee('value="alumno"', false);
        $this->post(route('coordinacion.personal.store'), $datos)
            ->assertSessionHasNoErrors()->assertRedirect(route('coordinacion.registros'));

        $cuenta = User::where('email', $datos['email'])->firstOrFail();
        $this->assertTrue($cuenta->hasRol('Alumno'));
        $this->assertSame('aprobado', $cuenta->estado_registro);
        $this->assertTrue($cuenta->debe_cambiar_password);
        $this->assertDatabaseCount('cupos_diarios_registro', 0);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $datos['email'], 'password' => $datos['password']])
            ->assertRedirect(route('password.initial.edit'));
    }

    public function test_only_approved_users_can_sign_in(): void
    {
        $this->seed();
        $email = '7123457@alumno.uptex.edu.mx';
        $password = 'MantrescPrueba123!';

        $this->post(route('register.store'), [
            'nombres' => 'Ana María', 'apellido_paterno' => 'Torres', 'apellido_materno' => 'Reyes',
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $password,
        ])->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $email, 'password' => $password])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $coordinadora = User::where('email', '9000001@coordinador.uptex.edu.mx')->firstOrFail();
        $alumna = User::where('email', $email)->firstOrFail();
        $this->assertSame('Ana María Torres Reyes', $alumna->name);
        $this->actingAs($coordinadora)->get(route('coordinacion.registros'))->assertOk()
            ->assertSee('pending-notification-access', false)
            ->assertSee('Solicitud de acceso pendiente')
            ->assertDontSee('pending-notification-reports', false);
        $this->post(route('coordinacion.registros.decidir', $alumna), ['decision' => 'aprobado']);
        $this->get(route('coordinacion.registros'))->assertDontSee('pending-notification-access', false);
        $this->post(route('logout'))->assertRedirect(route('home'));

        $this->post(route('login.store'), ['email' => $email, 'password' => $password])
            ->assertRedirect(route('reportes.index'));
        $this->assertAuthenticatedAs($alumna);
        $this->get(route('almacen.index'))->assertForbidden();
    }

    public function test_demo_user_can_sign_in_without_selecting_a_role(): void
    {
        $this->seed();

        $this->get(route('login'))->assertOk()->assertDontSee('Rol institucional');
        $this->post(route('login.store'), [
            'email' => '9000002@alumno.uptex.edu.mx',
            'password' => 'MantrescDemo2026!',
        ])->assertRedirect(route('reportes.index'));
        $this->assertAuthenticated();
    }

    public function test_registration_shows_required_name_fields_and_password_controls(): void
    {
        $this->get(route('register'))->assertOk()
            ->assertSee('Solo los alumnos pueden registrarse.')
            ->assertSee('name="nombres"', false)
            ->assertSee('name="apellido_paterno"', false)
            ->assertSee('name="apellido_materno"', false)
            ->assertSee('aria-controls="access-password"', false)
            ->assertSee('aria-controls="access-password-confirmation"', false)
            ->assertDontSee('name="rol"', false);

        $this->post(route('register.store'), [
            'email' => '7123457@alumno.uptex.edu.mx',
            'password' => 'MantrescPrueba123!',
            'password_confirmation' => 'MantrescPrueba123!',
        ])->assertSessionHasErrors(['nombres', 'apellido_paterno', 'apellido_materno']);
    }

    public function test_registration_rejects_a_staff_email(): void
    {
        $this->post(route('register.store'), [
            'nombres' => 'Ana',
            'apellido_paterno' => 'Torres',
            'apellido_materno' => 'Reyes',
            'email' => '7123458@tecnico.uptex.edu.mx',
            'password' => 'MantrescPrueba123!',
            'password_confirmation' => 'MantrescPrueba123!',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['email' => '7123458@tecnico.uptex.edu.mx']);
    }

    public function test_a_report_can_be_assigned_and_started_only_after_required_approval(): void
    {
        $this->travelTo(Carbon::parse('2026-12-03 06:15:23', 'America/Mexico_City'));
        $this->seed();
        Storage::fake('local');
        $alumna = User::where('email', '9000002@alumno.uptex.edu.mx')->firstOrFail();
        $coordinadora = User::where('email', '9000001@coordinador.uptex.edu.mx')->firstOrFail();
        $tecnico = User::where('email', '9000006@tecnico.uptex.edu.mx')->firstOrFail();
        $imagen = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aXwAAAABJRU5ErkJggg==');
        $hoy = now('America/Mexico_City');
        $edificio = Edificio::where('nombre', 'Edificio 1')->firstOrFail();
        $aula = $edificio->espacios()->where('nombre_espacio', 'Aula 1')->firstOrFail();
        $laboratorio = Espacio::where('nombre_espacio', 'Laboratorio de cómputo 1')->firstOrFail();
        $datos = [
            'id_edificio' => $edificio->getKey(),
            'id_espacio' => $aula->getKey(),
            'id_categoria' => CategoriaSolicitud::firstOrFail()->getKey(),
            'descripcion_falla' => 'La puerta del aula no cierra correctamente.',
        ];

        $this->actingAs($alumna)->get(route('reportes.create'))->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()')
            ->assertSee('data-open-camera', false)
            ->assertSee('data-evidence-previews', false)
            ->assertSee('Describe la falla del inmueble')
            ->assertSee('Fecha y hora del reporte')
            ->assertSee($hoy->format('d/m/Y · H:i'))
            ->assertDontSee('name="fecha_hallazgo"', false)
            ->assertDontSee('name="hora_hallazgo"', false)
            ->assertDontSee('name="id_categoria"', false);
        $this->post(route('reportes.store'), array_replace($datos, [
            'id_espacio' => $laboratorio->getKey(),
            'evidencia' => UploadedFile::fake()->createWithContent('falla.png', $imagen),
        ]))->assertSessionHasErrors('id_espacio');
        $this->assertDatabaseCount('solicitudes', 0);
        $this->post(route('reportes.store'), array_replace($datos, [
            'fecha_hallazgo' => $hoy->copy()->subDay()->toDateString(),
            'hora_hallazgo' => '18:00',
            'evidencia' => UploadedFile::fake()->createWithContent('falla.png', $imagen),
        ]))->assertSessionHasNoErrors()->assertRedirect(route('reportes.index'));
        $this->post(route('reportes.store'), $datos + [
            'evidencia' => UploadedFile::fake()->createWithContent('otra.png', $imagen),
        ])->assertSessionHasErrors('reporte');

        $orden = OrdenTrabajo::firstOrFail();
        $this->assertSame($hoy->toDateTimeString(), $orden->solicitud->fecha_hallazgo->toDateTimeString());
        $this->assertSame($aula->getKey(), $orden->solicitud->id_espacio);
        $rutaFoto = route('evidencias.solicitud', $orden->solicitud);
        $this->get($rutaFoto)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs(User::factory()->create())->get($rutaFoto)->assertNotFound();
        $this->actingAs($alumna);
        $this->get(route('reportes.index'))->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()')
            ->assertSee('src="'.$rutaFoto.'"', false);
        $this->assertSame(CategoriaSolicitud::INMUEBLE, $orden->solicitud->categoria->nombre_categoria);
        $this->actingAs($coordinadora)->get(route('coordinacion.registros'))->assertOk()
            ->assertSee('pending-notification-reports', false)
            ->assertSee('Reporte por revisar')
            ->assertSee(route('coordinacion.index', ['estado' => 'nuevas']));
        $this->actingAs($coordinadora)->post(route('coordinacion.ordenes.asignar', $orden), [
            'id_tecnico' => $tecnico->getKey(),
            'id_prioridad' => $orden->solicitud->id_prioridad,
            'alto_riesgo' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('requiere_aprobacion', $orden->refresh()->estado);

        $inicio = ['id_orden' => $orden->getKey(), 'horas_estimadas_sla' => 6];
        $this->actingAs($tecnico)->post(route('cuadrillas.estimar'), $inicio)->assertStatus(409);
        $this->actingAs($coordinadora)->post(route('coordinacion.ordenes.decidir', $orden), [
            'decision' => 'aprobar',
            'motivo' => 'Revisión de seguridad completada.',
        ])->assertSessionHasNoErrors();
        $this->actingAs($tecnico)->post(route('cuadrillas.estimar'), $inicio)
            ->assertSessionHasNoErrors()->assertRedirect(route('cuadrillas.index', ['estado' => 'proceso']));
        $this->assertDatabaseHas('ordenes_trabajo', ['id_orden' => $orden->getKey(), 'estado' => 'en_proceso', 'horas_estimadas_sla' => 6]);
        $this->actingAs($alumna)->get(route('reportes.estado'))->assertOk()
            ->assertSeeInOrder(['Reporte enviado', 'Técnico asignado', 'En mantenimiento', 'Solucionado y terminado'])
            ->assertSee('Tiempo estimado: 6 h');
        $this->actingAs($tecnico)->get(route('cuadrillas.index', ['estado' => 'proceso']))->assertOk()
            ->assertHeader('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()')
            ->assertSee('data-open-camera', false)
            ->assertSee('src="'.$rutaFoto.'"', false)
            ->assertSee('La puerta del aula no cierra correctamente.');
        $this->post(route('cuadrillas.actualizar'), [
            'id_orden' => $orden->getKey(),
            'estado' => 'resuelta',
            'evidencias' => [UploadedFile::fake()->createWithContent('solucion.png', $imagen)],
        ])->assertSessionHasNoErrors()->assertRedirect(route('cuadrillas.index', ['estado' => 'terminadas']));
        $this->assertDatabaseHas('ordenes_trabajo', ['id_orden' => $orden->getKey(), 'fecha_fin' => now()->toDateTimeString()]);
        $rutaCierre = route('evidencias.cierre', $orden->evidenciasCierre()->sole());
        $this->get($rutaCierre)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->actingAs(User::factory()->create())->get($rutaCierre)->assertNotFound();
        $this->actingAs($tecnico);
        $this->get(route('cuadrillas.index', ['estado' => 'terminadas']))->assertOk()
            ->assertSee('Evidencia de cierre')->assertSee('src="'.$rutaCierre.'"', false)->assertSee(now()->format('d/m/Y H:i'));
        $this->actingAs($alumna)->get(route('reportes.estado'))->assertOk()->assertSee('src="'.$rutaCierre.'"', false);
        $this->actingAs($coordinadora)->patch(route('coordinacion.ordenes.costo', $orden), [
            'costo_real' => 125.50,
            'justificacion_costo_real' => 'Se reemplazó el cable de alimentación.',
        ])->assertSessionHasNoErrors();
        $this->assertSame('125.50', $orden->refresh()->costo_real);
        $this->get(route('coordinacion.index', ['estado' => 'terminadas']))->assertOk()->assertSee('$125.50');

        $this->actingAs($alumna)->post(route('reportes.store'), array_replace($datos, [
            'fecha_hallazgo' => $hoy->toDateString(),
            'hora_hallazgo' => '13:20',
            'descripcion_falla' => 'La ventana del aula tiene el vidrio suelto.',
            'evidencia' => UploadedFile::fake()->createWithContent('ventana.png', $imagen),
        ]))->assertSessionHasNoErrors()->assertRedirect(route('reportes.index'));
    }

    public function test_coordination_manages_an_individual_inventory_item_in_its_space(): void
    {
        [$coordinadora, $profesora] = $this->prepararInventarioEscolar();
        $edificio = Edificio::where('nombre', 'Edificio 1')->firstOrFail();
        $espacio = $edificio->espacios()->where('nombre_espacio', 'Aula 1')->firstOrFail();
        $otroEspacio = $edificio->espacios()->where('nombre_espacio', 'Aula 2')->firstOrFail();
        $lista = route('coordinacion.bienes.index', $espacio);
        $alta = route('coordinacion.bienes.store', $espacio);
        $datos = [
            'nombre' => 'Mesa de trabajo',
            'tipo' => 'Mobiliario',
            'ubicacion_interna' => 'Junto a la pared norte',
            'marca' => 'Marca de ejemplo',
            'modelo' => 'Mesa 01',
            'serie_fabricante' => 'SER-123',
            'estado' => 'bueno',
            'observaciones' => 'Cubierta de madera.',
        ];

        $this->actingAs($profesora)->get($lista)->assertForbidden();
        $this->post($alta, $datos)->assertForbidden();
        $this->actingAs($coordinadora)->post($alta, $datos)->assertRedirect($lista)->assertSessionHasNoErrors();
        $bien = $espacio->bienes()->sole();
        $this->assertSame('E01-A01-MES-01', $bien->numero_serie);
        $this->get($lista)->assertOk()->assertSee('Mesa de trabajo 01')->assertDontSee('Junto a la pared norte')
            ->assertDontSee('<th scope="col">Serie del fabricante</th>', false)->assertDontSee('SER-123')->assertSee('Cubierta de madera.');
        $this->post($alta, $datos)->assertRedirect($lista)->assertSessionHasNoErrors();
        $this->assertTrue($espacio->bienes()->where('codigo_inventario', 'E01-A01-MES-02')->exists());
        $this->post(route('coordinacion.bienes.store', $otroEspacio), $datos)->assertSessionHasNoErrors();
        $this->assertSame('E01-A02-MES-01', $otroEspacio->bienes()->sole()->codigo_inventario);
        $tabla = $this->get($lista)->assertOk()
            ->assertSeeInOrder(['N.º de serie institucional', 'Nombre del artículo', 'Estado'])
            ->assertSee('Mesa de trabajo 01')->assertSee('Mesa de trabajo 02')
            ->assertSee('E01-A01-MES-01')->assertSee('E01-A01-MES-02')->assertDontSee('E01-A02-MES-01');
        $this->assertSame(1, substr_count($tabla->getContent(), '<table'));
        $this->get(route('coordinacion.bienes.edit', [$otroEspacio, $bien]))->assertNotFound();
        $eliminar = route('coordinacion.bienes.destroy', [$espacio, $bien]);
        $this->actingAs($profesora)->delete($eliminar)->assertForbidden();
        $this->actingAs($coordinadora)
            ->delete(route('coordinacion.bienes.destroy', [$otroEspacio, $bien]))->assertNotFound();
        $this->get($lista)->assertOk()->assertSee('Eliminar artículo');
        $this->delete($eliminar)->assertSessionHasErrors('confirmar_baja');
        $this->assertSame('bueno', $bien->refresh()->estado);
        $this->patch(route('coordinacion.bienes.update', [$espacio, $bien]), array_replace($datos, ['estado' => 'baja']))
            ->assertSessionHasErrors('estado');
        $this->delete($eliminar, ['confirmar_baja' => '1'])->assertRedirect($lista)->assertSessionHasNoErrors();
        $this->assertSame('baja', $bien->refresh()->estado);
        $this->get($lista)->assertOk()->assertDontSee($bien->numero_serie);
        $this->get($lista.'?buscar=E01-A01-MES-01&estado=baja')->assertOk()
            ->assertSee('E01-A01-MES-01')->assertDontSee('E01-A01-MES-02');
        $this->get($lista.'?buscar=SER-123&estado=bueno')->assertOk()
            ->assertSee('E01-A01-MES-02')->assertDontSee('E01-A01-MES-01');

        $anterior = $espacio->bienes()->create(array_replace($datos, [
            'serie_fabricante' => null,
            'numero_serie' => 'SER-123',
            'codigo_inventario' => 'DEMO-E001-A001-SIL-04',
            'nombre' => 'Silla docente',
        ]));
        $migracion = require database_path('migrations/2026_12_08_000002_renumerar_bienes_espacio.php');
        $migracion->up();
        $this->assertSame('E01-A01-SIL-04', $anterior->refresh()->codigo_inventario);
        $migracionSeries = require database_path('migrations/2026_12_08_000003_asignar_series_institucionales_a_bienes.php');
        $migracionSeries->up();
        $this->assertSame('E01-A01-SIL-04', $anterior->refresh()->numero_serie);
        $this->assertSame('SER-123', $anterior->serie_fabricante);
        $this->get($lista.'?buscar=DEMO-E001-A001-SIL-04')->assertOk()->assertSee('E01-A01-SIL-04');
    }

    public function test_coordinator_can_move_an_asset_without_changing_previous_reports(): void
    {
        [$coordinadora, $profesora] = $this->prepararInventarioEscolar();
        $origen = Edificio::where('nombre', 'Edificio 1')->firstOrFail()
            ->espacios()->where('nombre_espacio', 'Aula 1')->firstOrFail();
        $edificioDestino = Edificio::where('nombre', 'Edificio 2')->firstOrFail();
        $destino = $edificioDestino->espacios()->where('nombre_espacio', 'Aula 3')->firstOrFail();
        $otraAula = $edificioDestino->espacios()->where('nombre_espacio', 'Aula 4')->firstOrFail();
        $datos = [
            'nombre' => 'Silla de trabajo',
            'tipo' => 'Mobiliario',
            'ubicacion_interna' => 'Junto al escritorio',
            'estado' => 'bueno',
        ];
        $bien = $origen->bienes()->create($datos + ['codigo_inventario' => 'E01-A01-SIL-01', 'numero_serie' => 'E01-A01-SIL-01']);
        $destino->bienes()->create($datos + ['codigo_inventario' => 'E02-A03-SIL-01', 'numero_serie' => 'E02-A03-SIL-01']);
        $reporte = Solicitud::create([
            'id_usuario' => $profesora->getKey(),
            'id_espacio' => $origen->getKey(),
            'id_bien_espacio' => $bien->getKey(),
            'bien_reportado' => 'Silla de trabajo · E01-A01-SIL-01',
            'id_categoria' => CategoriaSolicitud::where('nombre_categoria', CategoriaSolicitud::INMUEBLE)->firstOrFail()->getKey(),
            'descripcion_falla' => 'El asiento se mueve.',
            'fecha_hallazgo' => now(),
        ]);

        $editar = route('coordinacion.bienes.edit', [$origen, $bien]);
        $actualizar = route('coordinacion.bienes.update', [$origen, $bien]);
        $traslado = $datos + ['id_espacio_destino' => $destino->getKey()];
        $this->actingAs($profesora)->patch($actualizar, $traslado)->assertForbidden();
        $this->actingAs($coordinadora)->get($editar)->assertOk()->assertSeeInOrder([
            '<optgroup label="Edificio 2">',
            '<option value="'.$destino->getKey().'"',
            'Aula 3',
            '</optgroup>',
        ], false)->assertSee('Buscar edificio o espacio');
        $this->get(route('coordinacion.bienes.index', ['espacio' => $origen, 'buscar' => 'trabajo sila']))
            ->assertOk()->assertSee('Silla de trabajo');
        $edificioDestino->forceFill(['baja_en' => now()])->save();
        $this->patch($actualizar, $traslado)->assertSessionHasErrors('id_espacio_destino');
        $this->assertEquals($origen->getKey(), $bien->refresh()->id_espacio);

        $edificioDestino->forceFill(['baja_en' => null])->save();
        $this->patch($actualizar, $traslado)->assertRedirect(route('coordinacion.bienes.index', $destino));
        $this->assertSame('E02-A03-SIL-02', $bien->refresh()->numero_serie);
        $this->assertSame($bien->numero_serie, $bien->codigo_inventario);
        $this->assertEquals($destino->getKey(), $bien->id_espacio);
        $this->assertEquals($origen->getKey(), $reporte->refresh()->id_espacio);
        $this->assertSame('Silla de trabajo · E01-A01-SIL-01', $reporte->bien_reportado);

        $this->patch($actualizar, $traslado)->assertNotFound();
        $this->patch(route('coordinacion.bienes.update', [$destino, $bien]), $datos + [
            'id_espacio_destino' => $otraAula->getKey(),
        ])->assertRedirect(route('coordinacion.bienes.index', $otraAula));
        $this->assertSame('E02-A04-SIL-01', $bien->refresh()->numero_serie);
    }

    public function test_a_technician_can_submit_and_view_a_personal_report(): void
    {
        $this->seed();
        Storage::fake('local');
        $tecnico = User::where('email_tipo', 'tecnico')->firstOrFail();
        $edificio = Edificio::where('nombre', 'Edificio 1')->firstOrFail();
        $aula = $edificio->espacios()->where('nombre_espacio', 'Aula 1')->firstOrFail();
        $foto = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aXwAAAABJRU5ErkJggg==');

        $this->actingAs($tecnico)->get(route('reportes.create'))->assertOk();
        $this->post(route('reportes.store'), [
            'id_edificio' => $edificio->getKey(),
            'id_espacio' => $aula->getKey(),
            'descripcion_falla' => 'La puerta no cierra bien.',
            'evidencia' => UploadedFile::fake()->createWithContent('evidencia.png', $foto),
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('reportes.index');

        $reporte = $tecnico->solicitudes()->where('descripcion_falla', 'La puerta no cierra bien.')->firstOrFail();
        $this->get(route('reportes.index'))->assertOk()->assertSee($reporte->descripcion_falla);
        $this->get(route('evidencias.solicitud', $reporte))->assertOk();
    }

    public function test_each_person_can_submit_three_reports_per_mexico_city_day(): void
    {
        $ahora = now('America/Mexico_City')->setDate(2026, 12, 7)->setTime(16, 0);
        $this->travelTo($ahora);
        $this->seed();
        Storage::fake('local');

        $alumnos = User::where('email_tipo', 'alumno')->orderBy('id')->get();
        $edificio = Edificio::where('nombre', 'Edificio 1')->firstOrFail();
        $aula = $edificio->espacios()->where('nombre_espacio', 'Aula 1')->firstOrFail();
        $foto = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aXwAAAABJRU5ErkJggg==');
        $enviar = fn (string $descripcion, string $fecha) => $this->post(route('reportes.store'), [
            'id_edificio' => $edificio->getKey(),
            'id_espacio' => $aula->getKey(),
            'fecha_hallazgo' => $fecha,
            'hora_hallazgo' => '10:00',
            'descripcion_falla' => $descripcion,
            'evidencia' => UploadedFile::fake()->createWithContent('evidencia.png', $foto),
        ]);

        $this->actingAs($alumnos[0]);
        foreach (['La puerta no cierra bien.', 'La ventana tiene el vidrio roto.', 'La mesa tiene floja una pata.'] as $descripcion) {
            $enviar($descripcion, '2026-12-07')->assertSessionHasNoErrors()->assertRedirect(route('reportes.index'));
        }
        $enviar('El pizarrón está flojo.', '2026-12-07')->assertSessionHasErrors([
            'reporte' => 'Ya registraste 3 reportes hoy. Podrás enviar otro mañana.',
        ]);
        $this->assertSame(3, $alumnos[0]->solicitudes()->count());

        $this->actingAs($alumnos[1]);
        $enviar('El pizarrón está flojo.', '2026-12-07')->assertSessionHasNoErrors();
        $this->assertSame(1, $alumnos[1]->solicitudes()->count());

        $this->travelTo($ahora->copy()->addDay());
        $this->actingAs($alumnos[0]);
        $enviar('El pizarrón está flojo.', '2026-12-08')->assertSessionHasNoErrors();
        $this->assertSame(4, $alumnos[0]->solicitudes()->count());
    }

    public function test_report_uses_the_selected_inventory_unit_or_an_unlisted_item(): void
    {
        $this->travelTo(now('America/Mexico_City')->setTime(13, 0));
        [, $profesora] = $this->prepararInventarioEscolar();
        Storage::fake('local');
        $edificio = Edificio::where('nombre', 'Edificio 1')->firstOrFail();
        $aula = $edificio->espacios()->where('nombre_espacio', 'Aula 1')->firstOrFail();
        $otraAula = $edificio->espacios()->where('nombre_espacio', 'Aula 2')->firstOrFail();
        $ficha = ['nombre' => 'Pupitre', 'tipo' => 'Mobiliario', 'ubicacion_interna' => 'Fila 1', 'estado' => 'bueno'];
        $bien = $aula->bienes()->create($ficha + ['codigo_inventario' => 'PUP-01']);
        $otroBien = $otraAula->bienes()->create($ficha + ['codigo_inventario' => 'PUP-02']);
        $foto = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aXwAAAABJRU5ErkJggg==');
        $datos = [
            'id_edificio' => $edificio->getKey(),
            'id_espacio' => $aula->getKey(),
            'fecha_hallazgo' => now('America/Mexico_City')->format('Y-m-d').'T10:00',
            'descripcion_falla' => 'El pupitre tiene la cubierta floja.',
        ];

        $this->actingAs($profesora)->getJson(route('reportes.bienes', $aula))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.codigo_inventario', 'PUP-01');
        $this->post(route('reportes.store'), $datos + [
            'bien' => 'Pupitre',
            'id_bien_espacio' => $otroBien->getKey(),
            'evidencia' => UploadedFile::fake()->createWithContent('evidencia.png', $foto),
        ])->assertSessionHasErrors('id_bien_espacio');
        $this->post(route('reportes.store'), $datos + [
            'bien' => 'Pupitre',
            'id_bien_espacio' => $bien->getKey(),
            'evidencia' => UploadedFile::fake()->createWithContent('evidencia.png', $foto),
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('reportes.index');
        $this->assertDatabaseHas('solicitudes', ['id_bien_espacio' => $bien->getKey(), 'bien_reportado' => 'Pupitre · PUP-01']);

        $this->post(route('reportes.store'), array_replace($datos, [
            'descripcion_falla' => 'La banca tiene una pata suelta.',
            'bien' => '__otro__',
            'nombre_bien' => 'Banca',
            'numero_bien' => '12',
            'evidencia' => UploadedFile::fake()->createWithContent('evidencia.png', $foto),
        ]))->assertSessionHasNoErrors()->assertRedirectToRoute('reportes.index');
        $this->assertDatabaseHas('solicitudes', ['id_bien_espacio' => null, 'bien_reportado' => 'Banca · 12']);
    }

    public function test_coordination_can_add_a_building_and_lab_to_the_report_catalog(): void
    {
        $this->seed();
        $coordinadora = User::where('email_tipo', 'coordinador')->firstOrFail();
        $alumna = User::where('email_tipo', 'alumno')->firstOrFail();
        $edificioDatos = ['nombre' => 'Edificio 6'];

        $this->actingAs($alumna)->post(route('coordinacion.ubicaciones.edificios'), $edificioDatos)
            ->assertForbidden();
        $this->actingAs($coordinadora)->post(route('coordinacion.ubicaciones.edificios'), $edificioDatos)
            ->assertRedirectToRoute('coordinacion.ubicaciones')->assertSessionHasNoErrors();
        $edificio = Edificio::where('nombre', 'Edificio 6')->firstOrFail();
        $this->post(route('coordinacion.ubicaciones.espacios'), [
            'id_edificio' => $edificio->getKey(),
            'nombre_espacio' => 'Laboratorio 1',
            'tipo_espacio' => 'Laboratorio',
        ])->assertRedirectToRoute('coordinacion.ubicaciones')->assertSessionHasNoErrors();

        $this->actingAs($alumna)->get(route('reportes.create'))->assertOk()
            ->assertSee('Edificio 6 · Laboratorio 1');
    }

    public function test_coordinator_can_retire_a_building_only_after_confirmation(): void
    {
        $this->seed();
        $coordinadora = User::where('email_tipo', 'coordinador')->firstOrFail();
        $alumna = User::where('email_tipo', 'alumno')->firstOrFail();
        $edificio = Edificio::where('nombre', 'Edificio 1')->firstOrFail();
        $espacio = $edificio->espacios()->firstOrFail();
        $url = route('coordinacion.ubicaciones.edificios.baja', $edificio);

        $this->actingAs($alumna)->delete($url, ['confirmar_baja' => '1'])->assertForbidden();
        $this->actingAs($coordinadora)->delete($url)->assertSessionHasErrors('confirmar_baja');
        $this->assertNull($edificio->refresh()->baja_en);
        $this->delete($url, ['confirmar_baja' => '1'])
            ->assertRedirectToRoute('coordinacion.ubicaciones')->assertSessionHasNoErrors();
        $this->assertNotNull($edificio->refresh()->baja_en);
        $this->assertTrue($edificio->espacios()->whereKey($espacio->getKey())->exists());

        $this->get(route('coordinacion.ubicaciones'))->assertOk()->assertSee('Dado de baja');
        $this->actingAs($alumna)->get(route('reportes.create'))->assertOk()
            ->assertDontSee('Edificio 1')->assertSee('Edificio 2');
        $this->getJson(route('reportes.bienes', $espacio))->assertNotFound();
        $this->post(route('reportes.store'), [
            'id_edificio' => $edificio->getKey(),
            'id_espacio' => $espacio->getKey(),
            'descripcion_falla' => 'Se dañó el mobiliario.',
            'evidencia' => UploadedFile::fake()->create('evidencia.jpg', 10, 'image/jpeg'),
        ])->assertSessionHasErrors('id_espacio');
    }

    public function test_clara_is_the_only_account_allowed_to_coordinate(): void
    {
        $this->seed();
        $clara = User::where('email', User::CORREO_COORDINADORA)->firstOrFail();
        $this->assertDatabaseMissing('users', ['email' => 'diego.mora@coordinador.mx']);
        $diego = User::factory()->create([
            'email' => 'diego.mora@coordinador.mx',
            'email_tipo' => 'coordinador',
            'password' => 'MantrescDemo2026!',
        ]);
        $diego->roles()->attach($clara->roles->firstOrFail());

        $this->post(route('login.store'), ['email' => $diego->email, 'password' => 'MantrescDemo2026!'])
            ->assertSessionHasErrors('email');
        $this->actingAs($diego)->get(route('coordinacion.index'))->assertRedirect(route('login'));
        $this->assertGuest();

        $clara->update(['email' => 'clara.ruiz@coordinador.mx']);
        $migration = require database_path('migrations/2026_12_03_145701_dejar_una_sola_cuenta_de_coordinacion.php');
        $migration->up();
        $this->assertSame('desactivado', $diego->refresh()->estado_registro);
        $migracionCorreo = require database_path('migrations/2026_12_07_112305_migrar_correos_demo_a_matriculas.php');
        $migracionCorreo->up();
        $this->assertSame('aprobado', $clara->refresh()->estado_registro);

        $this->actingAs($clara)->patch(route('coordinacion.cuentas.estado', $diego), ['estado' => 'aprobado'])
            ->assertForbidden();
        $this->get(route('coordinacion.index'))->assertOk();
    }

    public function test_coordinator_can_manage_technical_profiles(): void
    {
        $this->seed();
        $coordinadora = User::where('email', '9000001@coordinador.uptex.edu.mx')->firstOrFail();
        $tecnico = User::where('email', '9000006@tecnico.uptex.edu.mx')->firstOrFail();
        $datos = ['turno_tecnico' => 'vespertino'];

        $this->actingAs($tecnico)->patch(route('coordinacion.cuadrillas.actualizar', $tecnico), $datos)->assertForbidden();
        $this->actingAs($coordinadora)->get(route('coordinacion.cuadrillas'))->assertOk()->assertSee($tecnico->name)->assertDontSee('Especialidad');
        $this->patch(route('coordinacion.cuadrillas.actualizar', $tecnico), $datos)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('usuario_rol', ['id_usuario' => $tecnico->getKey(), ...$datos]);
    }

    public function test_coordinator_can_deactivate_and_reactivate_accounts_in_profiles_and_crews(): void
    {
        $this->seed();
        $coordinadora = User::where('email', '9000001@coordinador.uptex.edu.mx')->firstOrFail();
        $tecnico = User::where('email', '9000006@tecnico.uptex.edu.mx')->firstOrFail();
        $alumna = User::where('email', '9000002@alumno.uptex.edu.mx')->firstOrFail();
        $admin = User::factory()->create();
        $admin->roles()->attach(Rol::firstOrCreate(['nombre_rol' => 'Admin']));
        $url = route('coordinacion.cuentas.estado', $tecnico);
        $rolTecnico = $tecnico->roles->firstOrFail()->getKey();
        $rolAlumno = $alumna->roles->firstOrFail()->getKey();
        $directorioTecnico = route('coordinacion.registros', ['rol_directorio' => $rolTecnico]);

        $this->actingAs($tecnico)->patch($url, ['estado' => 'desactivado'])->assertForbidden();
        $this->actingAs($coordinadora)->get(route('coordinacion.registros'))
            ->assertOk()->assertSeeInOrder(['Solicitudes de acceso', 'Crear cuenta', 'Cuentas del sistema'])
            ->assertSee('<table class="warehouse-table">', false)
            ->assertDontSee($alumna->email)->assertDontSee($tecnico->email);
        $this->get($directorioTecnico)->assertOk()
            ->assertSee($tecnico->email)->assertDontSee($alumna->email);

        foreach ([$coordinadora, $admin] as $protegida) {
            $this->patch(route('coordinacion.cuentas.estado', $protegida), ['estado' => 'desactivado'])->assertForbidden();
        }

        $this->from($directorioTecnico)->patch($url, ['estado' => 'desactivado'])
            ->assertRedirect($directorioTecnico)->assertSessionHasNoErrors();
        $this->assertSame('desactivado', $tecnico->refresh()->estado_registro);
        $this->get(route('coordinacion.cuadrillas'))->assertOk()
            ->assertSeeInOrder(['9000007@tecnico.uptex.edu.mx', $tecnico->email])
            ->assertSee('Cuenta desactivada')->assertSee('Reactivar cuenta');
        $this->get($directorioTecnico)->assertOk()
            ->assertSeeInOrder(['9000007@tecnico.uptex.edu.mx', $tecnico->email]);
        $this->get(route('coordinacion.registros', ['rol_directorio' => $rolAlumno, 'buscar' => 'Torres Ána']))
            ->assertOk()->assertSee($alumna->email)->assertDontSee($tecnico->email);
        $this->get(route('coordinacion.cuadrillas', ['buscar' => '9000006']))
            ->assertOk()->assertSee($tecnico->email)->assertDontSee('9000007@tecnico.uptex.edu.mx');

        $this->actingAs($tecnico)->get(route('perfil.show'))->assertRedirect(route('login'));
        $this->assertGuest();
        $credenciales = ['email' => $tecnico->email, 'password' => 'MantrescDemo2026!'];
        $this->post(route('login.store'), $credenciales)->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($coordinadora)->from(route('coordinacion.cuadrillas'))
            ->patch($url, ['estado' => 'aprobado'])
            ->assertRedirect(route('coordinacion.cuadrillas'))->assertSessionHasNoErrors();
        $this->assertSame('aprobado', $tecnico->refresh()->estado_registro);
        $this->post(route('logout'));

        $this->post(route('login.store'), $credenciales)->assertRedirect(route('cuadrillas.index'));
        $this->assertAuthenticatedAs($tecnico);
    }

    public function test_duplicate_filter_matches_reports_from_the_same_location_and_category(): void
    {
        $this->seed();
        $coordinadora = User::where('email', '9000001@coordinador.uptex.edu.mx')->firstOrFail();
        $servicio = app(SolicitudService::class);
        $categoria = CategoriaSolicitud::firstOrFail()->getKey();

        foreach (['Iluminación intermitente' => 'Laboratorio 3', 'Una lámpara apagada' => 'laboratorio 3', 'Falla en otra ubicación' => 'Edificio B'] as $descripcion => $ubicacion) {
            $servicio->crearSolicitud([
                'ubicacion_libre' => $ubicacion,
                'id_categoria' => $categoria,
                'descripcion_falla' => $descripcion,
            ], $coordinadora);
        }

        $this->actingAs($coordinadora)->get(route('coordinacion.index', ['estado' => 'duplicados']))->assertOk()
            ->assertSee('Iluminación intermitente')->assertSee('Una lámpara apagada')->assertDontSee('Falla en otra ubicación')
            ->assertSee('name="principal"', false);

        [$principal, $duplicado, $otro] = Solicitud::orderBy('id_solicitud')->get()->all();
        $ruta = route('coordinacion.ordenes.vincular', $duplicado->ordenTrabajo);
        $bandeja = route('coordinacion.index', ['estado' => 'duplicados']);
        $this->from($bandeja)->post($ruta, ['principal' => $otro->getKey()])
            ->assertRedirect($bandeja)->assertSessionHasErrors('principal');
        $this->assertNull($duplicado->refresh()->id_solicitud_padre);
        $this->post($ruta, ['principal' => $principal->getKey()])
            ->assertRedirect($bandeja)->assertSessionHasNoErrors();
        $this->assertEquals($principal->getKey(), $duplicado->refresh()->id_solicitud_padre);
        $this->assertSame('cancelada_duplicada', $duplicado->ordenTrabajo->estado);
    }

    public function test_coordination_reviews_and_separates_automatically_grouped_reports(): void
    {
        $this->seed();
        $servicio = app(SolicitudService::class);
        $solicitantes = User::where('email_tipo', 'alumno')->orderBy('id')->take(2)->get();
        $coordinadora = User::where('email_tipo', 'coordinador')->firstOrFail();
        $edificio = Edificio::where('nombre', 'Edificio 1')->firstOrFail();
        $datos = [
            'id_edificio' => $edificio->getKey(),
            'ubicacion_libre' => 'Edificio 1 · Aula 1',
            'id_espacio' => $edificio->espacios()->where('nombre_espacio', 'Aula 1')->firstOrFail()->getKey(),
            'id_categoria' => CategoriaSolicitud::where('nombre_categoria', CategoriaSolicitud::INMUEBLE)->firstOrFail()->getKey(),
        ];
        $principal = $servicio->crearSolicitud($datos + ['descripcion_falla' => 'La puerta del aula no cierra.'], $solicitantes[0]);
        $duplicado = $servicio->crearSolicitud($datos + ['descripcion_falla' => 'LA PUERTA  DEL AULA NO CIERRA.'], $solicitantes[1]);
        $distinto = $servicio->crearSolicitud($datos + ['descripcion_falla' => 'La ventana del aula no abre.'], $solicitantes[1]);

        $this->assertEquals($principal->getKey(), $duplicado->id_solicitud_padre);
        $this->assertSame('cancelada_duplicada', $duplicado->ordenTrabajo->estado);
        $this->assertNull($distinto->id_solicitud_padre);
        $bandeja = route('coordinacion.index', ['estado' => 'duplicados']);
        $separar = route('coordinacion.ordenes.desvincular', [$principal->ordenTrabajo, $duplicado]);

        $this->actingAs($solicitantes[0])->delete($separar)->assertForbidden();
        $this->actingAs($coordinadora)->get($bandeja)->assertOk()
            ->assertSee('2 reportes de esta incidencia')->assertSee('LA PUERTA  DEL AULA NO CIERRA.')
            ->assertSee('Separar reporte #'.$duplicado->getKey());
        $otraOrden = route('coordinacion.ordenes.desvincular', [$distinto->ordenTrabajo, $duplicado]);
        $this->from($bandeja)->delete($otraOrden)->assertRedirect($bandeja)->assertSessionHasErrors('duplicado');
        $this->delete($separar)->assertRedirect($bandeja)->assertSessionHasNoErrors();

        $duplicado->refresh();
        $this->assertNull($duplicado->id_solicitud_padre);
        $this->assertSame('pendiente', $duplicado->estado);
        $this->assertSame('abierta', $duplicado->ordenTrabajo->estado);
        $this->get($bandeja)->assertOk()->assertDontSee('2 reportes de esta incidencia')
            ->assertSee('Agregar duplicado a este reporte');
        $agregar = route('coordinacion.ordenes.duplicados.agregar', $principal->ordenTrabajo);
        $this->post($agregar, ['duplicado' => $principal->ordenTrabajo->getKey()])
            ->assertSessionHasErrors('duplicado');
        $this->post($agregar, ['duplicado' => $distinto->ordenTrabajo->getKey()])
            ->assertRedirect($bandeja)->assertSessionHasNoErrors();
        $this->assertEquals($principal->getKey(), $distinto->refresh()->id_solicitud_padre);
        $this->get($bandeja)->assertOk()
            ->assertSee('2 reportes de esta incidencia')
            ->assertSee('Separar reporte #'.$distinto->getKey());
    }

    public function test_coordination_can_assign_additional_cost_and_technical_support(): void
    {
        $this->seed();
        $coordinadora = User::where('email_tipo', 'coordinador')->firstOrFail();
        $tecnico = User::where('email_tipo', 'tecnico')->firstOrFail();
        $reporte = app(SolicitudService::class)->crearSolicitud([
            'ubicacion_libre' => 'Aula 1',
            'id_categoria' => CategoriaSolicitud::where('nombre_categoria', CategoriaSolicitud::INMUEBLE)->firstOrFail()->getKey(),
            'descripcion_falla' => 'La puerta del aula no cierra.',
        ], $coordinadora);
        $orden = $reporte->ordenTrabajo;
        $asignar = route('coordinacion.ordenes.asignar', $orden);
        $datos = [
            'id_tecnico' => $tecnico->getKey(),
            'id_prioridad' => $reporte->id_prioridad,
            'costo_extra' => '1',
            'tecnico_extra' => '1',
        ];

        $this->actingAs($coordinadora)->get(route('coordinacion.index'))->assertOk()
            ->assertSee('name="monto_extra"', false)->assertSee('name="nombre_tecnico_apoyo"', false)
            ->assertDontSee('name="monto_estimado"', false);
        $this->post($asignar, $datos)
            ->assertSessionHasErrors(['monto_extra', 'nombre_tecnico_apoyo']);
        $this->assertSame('abierta', $orden->refresh()->estado);
        $this->post($asignar, $datos + ['monto_extra' => '25.75', 'nombre_tecnico_apoyo' => 'Apoyo externo del plantel'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('ordenes_trabajo', [
            'id_orden' => $orden->getKey(),
            'id_tecnico_apoyo' => null,
            'nombre_tecnico_apoyo' => 'Apoyo externo del plantel',
            'monto_estimado' => '25.75',
            'monto_extra' => '25.75',
            'estado' => 'requiere_aprobacion',
        ]);
        $this->get(route('coordinacion.index', ['estado' => 'autorizaciones']))->assertOk()
            ->assertSee('Costo adicional: $25.75')->assertSee('Costo estimado total: $25.75');
        $this->actingAs($tecnico)->get(route('cuadrillas.index'))->assertOk()->assertSee('Apoyo externo del plantel');
    }

    public function test_two_technicians_see_each_other_in_a_shared_assignment(): void
    {
        $this->seed();
        $coordinadora = User::where('email', '9000001@coordinador.uptex.edu.mx')->firstOrFail();
        $responsable = User::where('email', '9000006@tecnico.uptex.edu.mx')->firstOrFail();
        $apoyo = User::where('email', '9000007@tecnico.uptex.edu.mx')->firstOrFail();
        $reporte = app(SolicitudService::class)->crearSolicitud([
            'ubicacion_libre' => 'Aula 1',
            'id_categoria' => CategoriaSolicitud::where('nombre_categoria', CategoriaSolicitud::INMUEBLE)->firstOrFail()->getKey(),
            'descripcion_falla' => 'La puerta del aula se atora.',
        ], $coordinadora);
        $orden = $reporte->ordenTrabajo;
        $url = route('coordinacion.ordenes.asignar', $orden);
        $datos = ['id_tecnico' => $responsable->id, 'id_prioridad' => $reporte->id_prioridad];

        $this->actingAs($coordinadora)->get(route('coordinacion.index'))->assertOk()
            ->assertSee('name="id_tecnico_apoyo"', false);
        $this->post($url, $datos + ['id_tecnico_apoyo' => $responsable->id])
            ->assertSessionHasErrors('id_tecnico_apoyo');
        $this->patch(route('coordinacion.cuentas.estado', $apoyo), ['estado' => 'desactivado']);
        $this->post($url, $datos + ['id_tecnico_apoyo' => $apoyo->id])
            ->assertSessionHasErrors('id_tecnico_apoyo');
        $this->patch(route('coordinacion.cuentas.estado', $apoyo), ['estado' => 'aprobado']);
        $this->post($url, $datos + ['id_tecnico_apoyo' => $apoyo->id])
            ->assertSessionHasNoErrors()->assertRedirect();

        $this->assertDatabaseHas('ordenes_trabajo', [
            'id_orden' => $orden->getKey(), 'id_tecnico' => $responsable->id, 'id_tecnico_apoyo' => $apoyo->id,
        ]);
        foreach ([[$responsable, $apoyo], [$apoyo, $responsable]] as [$tecnico, $companero]) {
            $this->actingAs($tecnico)->get(route('cuadrillas.index'))->assertOk()->assertSeeInOrder([
                'Órdenes pendientes de atención',
                'Orden #'.$orden->getKey().' asignada',
                'Trabajarás con '.$companero->name,
                'Trabajarás con '.$companero->name,
            ]);
        }
    }

    public function test_coordination_can_deactivate_an_unstarted_report_with_a_reason(): void
    {
        $this->seed();
        $coordinadora = User::where('email_tipo', 'coordinador')->firstOrFail();
        $alumna = User::where('email_tipo', 'alumno')->firstOrFail();
        $reporte = app(SolicitudService::class)->crearSolicitud([
            'ubicacion_libre' => 'Aula 1',
            'id_categoria' => CategoriaSolicitud::where('nombre_categoria', CategoriaSolicitud::INMUEBLE)->firstOrFail()->getKey(),
            'descripcion_falla' => 'La mesa del frente se mueve.',
        ], $alumna);
        $orden = $reporte->ordenTrabajo;
        $ruta = route('coordinacion.ordenes.desactivar', $orden);
        $motivo = 'El salón está fuera de uso.';
        $datos = ['motivo_desactivacion' => $motivo];

        $this->actingAs($alumna)->patch($ruta, $datos)->assertForbidden();
        $this->actingAs($coordinadora)->patch($ruta)->assertSessionHasErrors('motivo_desactivacion');
        $orden->update(['estado' => 'en_proceso', 'fecha_inicio' => now()]);
        $this->patch($ruta, $datos)->assertSessionHasErrors('motivo_desactivacion');
        $orden->update(['estado' => 'abierta', 'fecha_inicio' => null]);
        $this->get(route('coordinacion.index'))->assertOk()->assertSee('Desactivar reporte');
        $desactivados = route('coordinacion.index', ['estado' => 'desactivados']);
        $this->get($desactivados)->assertOk()->assertSee('No hay reportes desactivados.')
            ->assertDontSee($reporte->descripcion_falla);
        $this->patch($ruta, $datos)->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame('cancelada', $orden->refresh()->estado);
        $this->assertSame('cancelada', $reporte->refresh()->estado);
        $this->assertDatabaseHas('historial_estados', [
            'id_orden' => $orden->getKey(),
            'id_usuario_cambio' => $coordinadora->getKey(),
            'estado_nuevo' => 'cancelada',
        ]);
        $this->get(route('coordinacion.historial', ['folio' => $reporte->getKey()]))->assertOk()
            ->assertSee('Reporte desactivado')->assertSee('Ver reporte completo');
        $this->get($desactivados)->assertOk()->assertSee('Estado: Desactivada')
            ->assertSee($reporte->descripcion_falla)->assertSee($motivo);
        $this->get(route('coordinacion.index', ['estado' => 'nuevas']))->assertOk()
            ->assertDontSee($reporte->descripcion_falla);
        $reporteActivo = app(SolicitudService::class)->crearSolicitud([
            'ubicacion_libre' => 'Aula 2',
            'id_categoria' => $reporte->id_categoria,
            'descripcion_falla' => 'La puerta del salón se atasca.',
        ], $alumna);
        $aviso = 'Se desactivó el reporte ya que no cumple con los requisitos solicitados.';
        $this->actingAs($alumna);
        foreach (['reportes.estado', 'reportes.index'] as $rutaReportes) {
            $estado = $this->get(route($rutaReportes))->assertOk()
                ->assertSeeInOrder([
                    'Reporte #'.$reporteActivo->getKey(),
                    'Reporte recibido',
                    'Reporte #'.$reporte->getKey(),
                    'Se desactivó tu reporte',
                    $aviso,
                ])->assertDontSee($motivo)->assertDontSee($reporte->descripcion_falla)
                ->assertSee($reporteActivo->descripcion_falla);
            $this->assertSame(1, substr_count($estado->getContent(), $aviso));
        }
    }

    public function test_technician_requests_materials_and_tools_together_without_seeing_stock(): void
    {
        $this->travelTo(now('America/Mexico_City')->setDate(2026, 12, 4)->setTime(14, 0));
        $this->seed();
        $coordinadora = User::where('email_tipo', 'coordinador')->firstOrFail();
        $tecnico = User::where('email_tipo', 'tecnico')->firstOrFail();
        $almacenista = User::where('email_tipo', 'almacen')->firstOrFail();
        $bisagra = SeccionAlmacen::where('nombre_seccion', 'Insumos')->firstOrFail()->materiales()
            ->create(['nombre_material' => 'Bisagra pesada', 'unidad_medida' => 'pieza']);
        $taladro = SeccionAlmacen::where('nombre_seccion', 'Herramientas')->firstOrFail()->materiales()
            ->create(['nombre_material' => 'Taladro de mano', 'unidad_medida' => 'pieza']);
        foreach ([$bisagra, $taladro] as $articulo) {
            $articulo->existencia()->create(['cantidad_disponible' => 37, 'stock_minimo' => 0]);
        }
        $solicitud = app(SolicitudService::class)->crearSolicitud([
            'ubicacion_libre' => 'Laboratorio 3',
            'id_categoria' => CategoriaSolicitud::firstOrFail()->getKey(),
            'descripcion_falla' => 'Se debe reparar la puerta del laboratorio.',
        ], $coordinadora);
        $orden = $solicitud->ordenTrabajo;
        app(CoordinacionService::class)->asignarTecnicoAOrden($orden, $tecnico, $coordinadora);

        $url = route('cuadrillas.material', $orden);
        $datos = ['fecha_recoleccion' => '2026-12-04', 'hora_recoleccion' => '14:01', 'horas_estimadas_sla' => 3];
        $material = ['id_material' => $bisagra->getKey(), 'cantidad' => 2];
        $herramienta = ['id_material' => $taladro->getKey(), 'cantidad' => 1];

        config(['almacen.dias_inhabiles' => ['2026-12-08']]);
        $preaviso = route('coordinacion.ordenes.preaviso', $orden);
        $this->actingAs($coordinadora)->get(route('coordinacion.index', ['estado' => 'asignadas']))->assertOk()
            ->assertSee('data-recoleccion-calendario', false)->assertSee('2026-12-08');
        foreach (['2026-12-03', '2026-12-05', '2026-12-06', '2026-12-08'] as $diaInvalido) {
            $this->post($preaviso, [
                'fecha_recoleccion' => $diaInvalido, 'hora_recoleccion' => '15:00', 'instrucciones' => 'Preparar material.',
            ])->assertSessionHasErrors('recoleccion');
        }
        $this->post($preaviso, [
            'fecha_recoleccion' => '2026-12-04', 'hora_recoleccion' => '14:00', 'instrucciones' => 'Preparar material.',
        ])->assertSessionHasErrors('recoleccion');
        $this->post($preaviso, [
            'fecha_recoleccion' => '2026-12-04', 'hora_recoleccion' => '15:00', 'instrucciones' => 'Preparar material.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->actingAs($tecnico)->get(route('cuadrillas.index'))->assertOk()
            ->assertSee('Agregar otro artículo')
            ->assertSee('2026-12-08')
            ->assertSeeInOrder(['data-material-dropdown', 'data-material-search', 'Materiales', 'Bisagra pesada', 'Herramientas', 'Taladro de mano'], false)
            ->assertSee('Lunes a viernes, de 07:00 a 19:00')
            ->assertSee('data-recoleccion-calendario', false)
            ->assertSee('type="time" name="hora_recoleccion"', false)
            ->assertDontSee('Ver más fechas')
            ->assertDontSee('37.00 pieza')->assertDontSee('37.00 disponibles');
        foreach ([
            ['2026-12-03', '18:00'],
            ['2026-12-08', '10:00'],
            ['2026-12-04', '14:00'],
            ['2026-12-04', '19:01'],
            ['2026-12-05', '10:00'],
            ['2026-12-06', '10:00'],
            ['2026-12-07', '06:59'],
        ] as [$fecha, $hora]) {
            $this->post($url, array_replace($datos + ['insumos' => [$material, $herramienta]], [
                'fecha_recoleccion' => $fecha, 'hora_recoleccion' => $hora,
            ]))->assertSessionHasErrors('recoleccion');
        }
        $this->post($url, $datos + ['insumos' => [$material, $material]])->assertSessionHasErrors();
        $this->post($url, $datos + ['insumos' => [$material, array_replace($herramienta, ['cantidad' => 38])]])
            ->assertSessionHasErrors('insumos');
        $this->assertEquals(0, $bisagra->existencia()->firstOrFail()->cantidad_reservada);
        $this->assertSame('asignada', $orden->refresh()->estado);

        $this->post($url, $datos + ['insumos' => [$material, $herramienta]])->assertSessionHasNoErrors();
        $this->assertSame('en_proceso', $orden->refresh()->estado);
        $this->assertEquals(2, $bisagra->existencia()->firstOrFail()->cantidad_reservada);
        $this->assertEquals(1, $taladro->existencia()->firstOrFail()->cantidad_reservada);
        $registros = BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')->get();
        $this->assertCount(2, $registros);
        $this->actingAs($almacenista)->get(route('almacen.requisiciones'))->assertOk()
            ->assertSee('Bisagra pesada')->assertSee('Taladro de mano');
    }

    public function test_material_can_be_reserved_dispatched_once_and_partially_returned(): void
    {
        $this->seed();

        $almacenista = User::where('email', '9000008@almacen.uptex.edu.mx')->firstOrFail();
        $coordinadora = User::where('email', '9000001@coordinador.uptex.edu.mx')->firstOrFail();
        $tecnico = User::where('email', '9000006@tecnico.uptex.edu.mx')->firstOrFail();

        $this->actingAs($almacenista)->post(route('almacen.material.store'), [
            'nombre_material' => 'Cable de prueba',
            'id_seccion' => SeccionAlmacen::firstOrFail()->getKey(),
            'unidad_medida' => 'metro',
        ])->assertSessionHasNoErrors();
        $material = Material::firstOrFail();
        $this->post(route('almacen.entrada', $material), ['cantidad' => 10, 'motivo' => 'Carga inicial'])
            ->assertSessionHasNoErrors();

        $solicitud = app(SolicitudService::class)->crearSolicitud([
            'ubicacion_libre' => 'Laboratorio 3',
            'id_categoria' => CategoriaSolicitud::firstOrFail()->getKey(),
            'descripcion_falla' => 'Se debe reemplazar un cable.',
        ], $coordinadora);

        $orden = $solicitud->ordenTrabajo()->firstOrFail();
        app(CoordinacionService::class)->asignarTecnicoAOrden($orden, $tecnico, $coordinadora);
        $requisicion = [
            'id_material' => $material->getKey(),
            'cantidad' => 4,
            'recoleccion' => now('America/Mexico_City')->nextWeekday()->setTime(10, 0)->format('Y-m-d\TH:i'),
            'horas_estimadas_sla' => 3,
        ];

        $this->actingAs($coordinadora)->get(route('coordinacion.index'))->assertOk()
            ->assertDontSee('Se debe reemplazar un cable.');
        $this->get(route('coordinacion.index', ['estado' => 'proceso']))->assertOk()
            ->assertDontSee('Se debe reemplazar un cable.');
        $this->get(route('coordinacion.index', ['estado' => 'asignadas']))->assertOk()
            ->assertSee('Volver a pendientes')->assertSee('Se debe reemplazar un cable.')->assertSee($tecnico->name);

        $panel = $this->actingAs($tecnico)->get(route('cuadrillas.index'))->assertOk()
            ->assertSee('Se debe reemplazar un cable.')->assertSee('Aceptar sin material')
            ->assertSee('formaction="'.route('cuadrillas.material', $orden).'"', false);
        $this->assertSame(1, substr_count($panel->getContent(), 'name="horas_estimadas_sla"'));
        $this->get(route('cuadrillas.index', ['estado' => 'proceso']))->assertOk()->assertDontSee('Se debe reemplazar un cable.');
        $this->post(route('cuadrillas.material', $orden), array_replace($requisicion, ['cantidad' => 11]))
            ->assertSessionHasErrors('cantidad');
        $this->assertSame('asignada', $orden->refresh()->estado);
        $this->post(route('cuadrillas.material', $orden), $requisicion)
            ->assertSessionHasNoErrors()->assertRedirect(route('cuadrillas.index', ['estado' => 'proceso']));
        $this->assertSame('en_proceso', $orden->refresh()->estado);
        $this->get(route('cuadrillas.index'))->assertOk()->assertDontSee('Se debe reemplazar un cable.');
        $this->get(route('cuadrillas.index', ['estado' => 'proceso']))->assertOk()->assertSee('Se debe reemplazar un cable.');
        $this->post(route('cuadrillas.material', $orden), $requisicion)->assertSessionHasErrors([
            'id_material' => 'Ya existe una requisición pendiente de este material para la orden.',
        ]);

        $reemplazo = User::where('email', '9000007@tecnico.uptex.edu.mx')->firstOrFail();
        $reasignar = route('coordinacion.ordenes.reasignar', $orden);
        $inicio = $orden->fecha_inicio;
        $this->patch($reasignar, ['id_tecnico' => $reemplazo->id])->assertForbidden();
        $this->actingAs($coordinadora)->get(route('coordinacion.index'))->assertOk()
            ->assertSee('Pendientes')->assertDontSee('Se debe reemplazar un cable.');
        $this->get(route('coordinacion.index', ['estado' => 'proceso']))->assertOk()->assertSee('Cambiar técnico asignado');
        $this->patch($reasignar, ['id_tecnico' => $reemplazo->id])->assertSessionHasNoErrors();
        $this->actingAs($tecnico)->get(route('cuadrillas.index', ['estado' => 'proceso']))
            ->assertOk()->assertDontSee('Se debe reemplazar un cable.');
        $this->actingAs($reemplazo)->get(route('cuadrillas.index', ['estado' => 'proceso']))
            ->assertOk()->assertSee('Se debe reemplazar un cable.');
        $this->actingAs($coordinadora);
        $this->patch($reasignar, ['id_tecnico' => $tecnico->id])->assertSessionHasNoErrors();
        $this->patch(route('coordinacion.cuentas.estado', $tecnico), ['estado' => 'desactivado'])->assertSessionHasNoErrors();

        $this->get(route('coordinacion.index', ['estado' => 'proceso']))->assertOk()
            ->assertSee('Técnico responsable desactivado')->assertSee('Reasignar orden');
        $this->patch($reasignar, ['id_tecnico' => $tecnico->id])->assertSessionHasErrors('id_tecnico');
        $this->patch($reasignar, ['id_tecnico' => $reemplazo->id])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($reemplazo->id, (int) $orden->refresh()->id_tecnico);
        $this->assertSame('en_proceso', $orden->estado);
        $this->assertEquals($inicio, $orden->fecha_inicio);
        $this->assertDatabaseHas('bitacora_sistema', ['accion' => 'REASIGNACION_TECNICO', 'id_usuario' => $coordinadora->id]);

        $this->actingAs($reemplazo)->get(route('cuadrillas.index', ['estado' => 'proceso']))
            ->assertOk()->assertSee('Se debe reemplazar un cable.');
        $this->post(route('cuadrillas.material', $orden), $requisicion)->assertSessionHasErrors('id_material');
        $this->actingAs($almacenista)->get(route('almacen.requisiciones'))
            ->assertOk()->assertSee('Responsable actual: '.$reemplazo->name);

        $registro = BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')->sole();
        $this->assertSame($tecnico->id, (int) $registro->id_usuario);
        $this->actingAs($almacenista)->post(route('almacen.requisiciones.despacho', $registro))->assertRedirect();
        $this->post(route('almacen.requisiciones.despacho', $registro))->assertStatus(409);
        $this->get(route('almacen.requisiciones'))->assertOk()->assertSee('Pendiente de recoger')->assertSee('Ver reporte de salida');
        $this->actingAs($coordinadora)->get(route('coordinacion.requisiciones', ['orden' => $orden->getKey()]))
            ->assertOk()->assertSee('Pendiente de recoger')->assertSee('Ver reporte de salida')
            ->assertSee('Volver a incidencias')->assertDontSee('Aprobar y registrar salida');
        $this->get(route('coordinacion.movimientos', ['requisicion' => $registro->getKey()]))
            ->assertOk()->assertSee('Volver a requisiciones');
        $this->actingAs($almacenista)->post(route('almacen.requisiciones.recoleccion', $registro), ['recoleccion' => 'recogido'])->assertRedirect();
        $this->get(route('almacen.requisiciones'))->assertOk()->assertDontSee('Ver reporte de salida');
        $this->get(route('almacen.requisiciones', ['vista' => 'recogidas']))->assertOk()
            ->assertSee('Material recogido')->assertSee('Ver reporte de salida');
        $this->actingAs($reemplazo)->get(route('cuadrillas.index', ['estado' => 'proceso']))
            ->assertOk()->assertSee('Material recogido')->assertSee('Último movimiento de Almacén');
        $this->actingAs($almacenista);
        $this->post(route('almacen.requisiciones.devolucion', $registro), [
            'cantidad' => 1,
            'motivo' => 'Se usaron tres metros y se devolvió el sobrante.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('existencias', [
            'id_material' => $material->getKey(),
            'cantidad_disponible' => 7,
            'cantidad_reservada' => 0,
        ]);
        $this->get(route('almacen.movimientos', ['tipo' => 'salida']))->assertOk()
            ->assertSee('Cable de prueba')->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 1
                && $movimientos->first()->tipo_movimiento === 'salida');
        $fechaMovimiento = MovimientoMaterial::where('id_orden', $orden->getKey())->firstOrFail()->fecha_movimiento->copy()->setTimezone('America/Mexico_City');
        $this->get(route('almacen.movimientos', [
            'buscar' => 'prueba cable',
            'fecha_desde' => $fechaMovimiento->toDateString(),
            'fecha_hasta' => $fechaMovimiento->toDateString(),
        ]))->assertOk()->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 3);
        $this->get(route('almacen.movimientos', [
            'buscar' => 'prueba cable',
            'fecha_hasta' => $fechaMovimiento->copy()->subDay()->toDateString(),
        ]))->assertOk()->assertViewHas('movimientos', fn ($movimientos): bool => $movimientos->total() === 0);
        $this->actingAs($coordinadora)->get(route('coordinacion.index', ['estado' => 'proceso']))->assertOk()
            ->assertSee('Cable de prueba · 3.00 metro');
    }

    public function test_coordinator_can_request_catalog_and_unlisted_items_without_starting_the_order(): void
    {
        $this->seed();
        $this->seed(InventarioDemoSeeder::class);
        $coordinadora = User::where('email_tipo', 'coordinador')->firstOrFail();
        $tecnico = User::where('email_tipo', 'tecnico')->firstOrFail();
        $material = Material::where('codigo_qr_barras', 'DEMO-MOBILIARIO-1')->sole();
        $solicitud = app(SolicitudService::class)->crearSolicitud([
            'ubicacion_libre' => 'Laboratorio 3',
            'id_categoria' => CategoriaSolicitud::firstOrFail()->getKey(),
            'descripcion_falla' => 'Se necesita una pieza para el mobiliario.',
        ], $coordinadora);
        $orden = $solicitud->ordenTrabajo()->firstOrFail();
        app(CoordinacionService::class)->asignarTecnicoAOrden($orden, $tecnico, $coordinadora);

        $url = route('coordinacion.ordenes.requisicion', $orden);
        $datos = [
            'insumos' => [['id_material' => $material->getKey(), 'cantidad' => 1]],
            'material_especial' => 'Pieza fuera de catálogo',
            'cantidad_especial' => 2,
            'recoleccion' => now('America/Mexico_City')->nextWeekday()->setTime(10, 0)->format('Y-m-d\TH:i'),
        ];

        $this->actingAs($tecnico)->post($url, $datos)->assertForbidden();
        $this->actingAs($coordinadora)->get(route('coordinacion.index', ['estado' => 'asignadas']))
            ->assertOk()->assertSee($url)->assertSee('Agregar otro artículo')->assertSee('Material no listado');
        $this->post($url, $datos)->assertSessionHasNoErrors();
        $this->assertSame('asignada', $orden->refresh()->estado);
        $this->assertDatabaseHas('existencias', ['id_material' => $material->getKey(), 'cantidad_reservada' => 1]);
        $this->assertSame(2, BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')
            ->where('id_usuario', $coordinadora->id)->count());
    }

    public function test_out_of_catalog_request_can_be_linked_approved_and_restocked_if_uncollected(): void
    {
        $this->seed();
        $this->seed(InventarioDemoSeeder::class);
        $coordinadora = User::where('email_tipo', 'coordinador')->firstOrFail();
        $tecnico = User::where('email_tipo', 'tecnico')->firstOrFail();
        $almacenista = User::where('email_tipo', 'almacen')->firstOrFail();
        $material = Material::where('codigo_qr_barras', 'DEMO-MOBILIARIO-1')->sole();
        $solicitud = app(SolicitudService::class)->crearSolicitud([
            'ubicacion_libre' => 'Laboratorio 3',
            'id_categoria' => CategoriaSolicitud::firstOrFail()->getKey(),
            'descripcion_falla' => 'Se necesita una pieza para el mobiliario.',
        ], $coordinadora);
        $orden = $solicitud->ordenTrabajo()->firstOrFail();
        app(CoordinacionService::class)->asignarTecnicoAOrden($orden, $tecnico, $coordinadora);

        $this->actingAs($tecnico)->post(route('cuadrillas.material.fuera-catalogo', $orden), [
            'nombre_material' => 'Pieza solicitada fuera de catálogo',
            'cantidad' => 1,
            'recoleccion' => now('America/Mexico_City')->nextWeekday()->setTime(10, 0)->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $registro = BitacoraSistema::where('accion', 'REQUISICION_MATERIALES_ALMACEN')->sole();
        $aprobar = route('almacen.requisiciones.despacho', $registro);
        $recoleccion = route('almacen.requisiciones.recoleccion', $registro);
        $this->actingAs($coordinadora)->get(route('coordinacion.requisiciones', ['orden' => $orden->getKey()]))
            ->assertOk()->assertSee('Pieza solicitada fuera de catálogo')->assertSee('Pendiente de aprobación')
            ->assertDontSee('Aprobar y registrar salida');
        $this->post($aprobar, ['id_material' => $material->getKey()])->assertForbidden();
        $this->actingAs($almacenista)->get(route('almacen.requisiciones'))->assertOk()
            ->assertSee('Requisición por aprobar')->assertSee('Pieza solicitada fuera de catálogo')
            ->assertSee('Vincular material del inventario');
        $this->post($aprobar)->assertSessionHasErrors('id_material');
        $stock = (float) $material->existencia()->firstOrFail()->cantidad_disponible;
        $this->post($aprobar, ['id_material' => $material->getKey()])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('existencias', ['id_material' => $material->getKey(), 'cantidad_disponible' => $stock - 1]);
        $this->post($recoleccion, ['recoleccion' => 'no_recogido'])->assertSessionHasNoErrors();
        $this->post($recoleccion, ['recoleccion' => 'no_recogido'])->assertConflict();
        $this->assertDatabaseHas('existencias', ['id_material' => $material->getKey(), 'cantidad_disponible' => $stock]);
        $this->assertDatabaseHas('movimientos_material', [
            'id_orden' => $orden->getKey(), 'tipo_movimiento' => 'entrada', 'motivo' => 'Reintegro por material no recogido',
        ]);
        $this->actingAs($coordinadora)->get(route('coordinacion.requisiciones', ['orden' => $orden->getKey()]))
            ->assertOk()->assertSee('Material no recogido')->assertSee('Ver reporte de salida');
    }

    public function test_recurring_maintenance_creates_one_order_per_occurrence(): void
    {
        $this->seed();

        $coordinadora = User::where('email', '9000001@coordinador.uptex.edu.mx')->firstOrFail();
        $fecha = now()->addDay()->startOfMinute();
        $this->actingAs($coordinadora)->get(route('coordinacion.registros'))->assertOk()
            ->assertSeeInOrder(['Solicitudes de acceso', 'Crear cuenta'])
            ->assertDontSee('Publicar aviso de mantenimiento');
        $this->get(route('coordinacion.avisos.index'))->assertOk()
            ->assertSee('Publicar aviso de mantenimiento')
            ->assertDontSee('Crear cuenta')->assertDontSee('Electrónico');
        $aviso = [
            'titulo' => 'Revisión mensual de instalaciones',
            'fecha' => $fecha->format('Y-m-d\TH:i'),
            'ubicacion' => 'Aulas del edificio A',
            'intervalo_dias' => 30,
        ];
        $this->from(route('coordinacion.avisos.index'))->post(route('coordinacion.avisos'), $aviso + [
            'id_categoria' => CategoriaSolicitud::where('nombre_categoria', 'Electrónico')->firstOrFail()->getKey(),
        ])->assertSessionHasErrors('id_categoria');
        $this->assertDatabaseCount('avisos_mantenimiento', 0);

        $this->post(route('coordinacion.avisos'), $aviso + [
            'id_categoria' => CategoriaSolicitud::where('nombre_categoria', CategoriaSolicitud::INMUEBLE)->firstOrFail()->getKey(),
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('coordinacion.avisos.index');
        $this->get(route('home'))->assertSee('Revisión mensual de instalaciones');

        $this->travelTo($fecha->copy()->addMinute(), function (): void {
            $this->artisan('mantenimiento:generar-preventivas')->assertExitCode(0);
            $this->artisan('mantenimiento:generar-preventivas')->assertExitCode(0);
            $this->assertDatabaseCount('ordenes_trabajo', 1);
            $this->assertDatabaseCount('avisos_mantenimiento', 2);
        });
    }

    public function test_institutional_password_recovery_uses_a_single_use_code(): void
    {
        $this->seed();
        $alumna = User::where('email', '9000002@alumno.uptex.edu.mx')->firstOrFail();
        $this->get(route('login'))->assertSee('¿Olvidaste tu contraseña?');
        $datos = $this->solicitarCodigoDeRecuperacion($alumna);

        $this->travel(299)->seconds();
        $this->post(route('password.update'), $datos)->assertRedirectToRoute('login');
        $this->assertTrue(Hash::check($datos['password'], $alumna->fresh()->password));

        $this->post(route('password.update'), $datos)->assertSessionHasErrors('codigo');
    }

    public function test_institutional_password_recovery_code_expires_at_five_minutes(): void
    {
        $this->seed();
        $alumna = User::where('email', '9000002@alumno.uptex.edu.mx')->firstOrFail();
        $datos = $this->solicitarCodigoDeRecuperacion($alumna);

        $this->travel(5)->minutes();
        $this->post(route('password.update'), $datos)->assertSessionHasErrors('codigo');
        $this->assertSame($alumna->password, $alumna->fresh()->password);
    }

    public function test_institutional_password_recovery_limits_daily_email_per_account(): void
    {
        $this->seed();
        $ana = ['email' => '9000002@alumno.uptex.edu.mx'];
        $luis = ['email' => '9000003@alumno.uptex.edu.mx'];
        $transporte = Mail::mailer('array')->getSymfonyTransport();
        $this->travelTo(now('America/Mexico_City')->setTime(23, 40));

        for ($i = 0; $i < 10; $i++) {
            $this->post(route('password.email'), $ana)->assertRedirectToRoute('password.reset');
            $this->travel(61)->seconds();
        }

        $this->post(route('password.email'), $ana)->assertRedirectToRoute('password.reset');
        $this->assertCount(10, $transporte->messages());

        $this->post(route('password.email'), $luis)->assertRedirectToRoute('password.reset');
        $this->assertCount(11, $transporte->messages());

        $this->travelTo(now('America/Mexico_City')->addDay()->startOfDay());
        $this->post(route('password.email'), $ana)->assertRedirectToRoute('password.reset');
        $this->assertCount(12, $transporte->messages());
    }

    /** @return array{email: string, codigo: string, password: string, password_confirmation: string} */
    private function solicitarCodigoDeRecuperacion(User $alumna): array
    {
        $this->freezeSecond();
        $this->post(route('password.email'), ['email' => $alumna->email])->assertRedirectToRoute('password.reset');
        $this->get(route('password.reset'))->assertSee('Código de 6 dígitos');

        $correo = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame($alumna->email, $correo->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $correo->getTextBody(), $coincidencia));
        $this->assertStringNotContainsString('http', $correo->getTextBody());

        return [
            'email' => $alumna->email,
            'codigo' => $coincidencia[1],
            'password' => 'NuevaClave!2026',
            'password_confirmation' => 'NuevaClave!2026',
        ];
    }

    /** @return array{User, User} */
    private function prepararInventarioEscolar(): array
    {
        config(['auth.correo_coordinadora' => 'coordinacion@example.test']);
        $usuarios = [];
        foreach (['coordinador' => 'coordinacion@example.test', 'profesor' => 'docente@example.test'] as $tipo => $correo) {
            $usuario = User::factory()->create([
                'email' => $correo,
                'email_tipo' => $tipo,
                'estado_registro' => 'aprobado',
                'debe_cambiar_password' => false,
            ]);
            $usuario->roles()->attach(Rol::firstOrCreate(['nombre_rol' => ucfirst($tipo)]));
            $usuarios[] = $usuario;
        }

        CategoriaSolicitud::firstOrCreate(['nombre_categoria' => CategoriaSolicitud::INMUEBLE]);
        MatrizPrioridad::firstOrCreate(['nivel' => 'Media'], ['tiempo_respuesta_hrs' => 24]);
        $plantel = Plantel::firstOrCreate(['nombre' => Plantel::PRINCIPAL], ['direccion' => 'Prueba']);
        foreach ([1 => [1, 2], 2 => [3, 4]] as $numero => $aulas) {
            $edificio = $plantel->edificios()->create(['nombre' => 'Edificio '.$numero]);
            foreach ($aulas as $aula) {
                $edificio->espacios()->create(['nombre_espacio' => 'Aula '.$aula, 'tipo_espacio' => 'Aula', 'piso' => 'Planta baja']);
            }
        }

        return $usuarios;
    }
}
