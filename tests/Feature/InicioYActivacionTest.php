<?php

namespace Tests\Feature;

use App\Models\CategoriaSolicitud;
use App\Models\OrdenTrabajo;
use App\Models\Rol;
use App\Models\Solicitud;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class InicioYActivacionTest extends TestCase
{
    use RefreshDatabase;

    public static function perfiles(): array
    {
        return [
            'coordinacion' => ['coordinador', 'Resumen de coordinación', 'coordinacion.inventario', 'almacen.index'],
            'tecnico' => ['tecnico', 'Resumen de trabajo técnico', 'cuadrillas.index', 'coordinacion.index'],
            'almacen' => ['almacen', 'Resumen de almacén', 'almacen.index', 'coordinacion.index'],
            'docente' => ['profesor', 'Resumen de reportes docentes', 'reportes.index', 'coordinacion.index'],
            'personal' => ['personal', 'Resumen de reportes de personal', 'reportes.index', 'almacen.index'],
        ];
    }

    #[DataProvider('perfiles')]
    public function test_el_inicio_muestra_y_guarda_solo_accesos_del_perfil(string $tipo, string $titulo, string $permitido, string $prohibido): void
    {
        $usuario = $this->cuenta($tipo, $tipo === 'coordinador' ? User::CORREO_COORDINADORA : null);
        $credenciales = ['email' => $usuario->email, 'password' => 'password'];

        $this->post(route('login.store'), $credenciales)->assertRedirectToRoute('dashboard');
        $this->withSession(['rol_activo' => 'coordinador'])->get(route('dashboard'))->assertOk()
            ->assertSee($titulo)->assertSee(route($permitido))->assertDontSee(route($prohibido));

        $this->from(route('dashboard'))->put(route('inicio.accesos.update'), ['accesos' => [$prohibido]])
            ->assertSessionHasErrors('accesos.0');
        $this->from(route('dashboard'))->put(route('inicio.accesos.update'), ['accesos' => [$permitido, $permitido]])
            ->assertSessionHasErrors('accesos.0');

        $orden = ['perfil.show', $permitido];
        $this->put(route('inicio.accesos.update'), ['accesos' => [...$orden, null]])
            ->assertSessionHasNoErrors()->assertRedirectToRoute('dashboard');
        $this->post(route('logout'));
        $this->post(route('login.store'), $credenciales)->assertRedirectToRoute('dashboard');
        $this->get(route('dashboard'))->assertOk()->assertViewHas('seleccion', $orden);
        $this->get(route($permitido))->assertOk();

        $this->put(route('inicio.accesos.update'), ['accesos' => [null, null]])->assertRedirectToRoute('dashboard');
        $this->get(route('dashboard'))->assertOk()->assertViewHas('seleccion', []);
    }

    public function test_coordinacion_precarga_un_correo_personal_y_su_titular_lo_activa_con_codigo(): void
    {
        config(['mail.default' => 'array']);
        $coordinadora = $this->cuenta('coordinador', User::CORREO_COORDINADORA);
        $email = 'mantenimiento@gmail.com';
        $password = 'AccesoSeguro43!';

        $this->actingAs($coordinadora)->post(route('coordinacion.personal.store'), [
            'email' => strtoupper($email),
            'name' => 'Cuenta precargada',
            'rol' => 'personal',
        ])->assertSessionHasNoErrors()->assertRedirectToRoute('coordinacion.registros');
        $this->post(route('coordinacion.personal.store'), [
            'email' => $email, 'name' => 'Duplicado', 'rol' => 'tecnico',
        ])->assertSessionHasErrors('email');

        $this->post(route('logout'));
        $this->get(route('login'))->assertSee('Activar mi cuenta');
        $this->post(route('login.store'), ['email' => $email, 'password' => $password])->assertSessionHasErrors('email');
        $this->post(route('register.store'), ['email' => $email])->assertSessionHasNoErrors()->assertRedirectToRoute('register');

        $correo = Mail::getSymfonyTransport()->messages()->sole()->getOriginalMessage();
        $this->assertSame($email, $correo->getTo()[0]->getAddress());
        $this->assertSame(1, preg_match('/\b([0-9]{6})\b/', $correo->getTextBody(), $codigo));
        $datos = ['email' => $email, 'codigo' => $codigo[1], 'password' => $password, 'password_confirmation' => $password];

        $this->post(route('register.complete'), [...$datos, 'rol' => 'coordinador'])->assertSessionHasErrors('rol');
        $this->post(route('register.complete'), [...$datos, 'codigo' => $codigo[1] === '000000' ? '000001' : '000000'])->assertSessionHasErrors('codigo');
        $this->post(route('register.complete'), $datos)->assertSessionHasNoErrors()->assertRedirectToRoute('login');
        $this->assertDatabaseHas('users', ['email' => $email, 'estado_registro' => 'aprobado', 'email_tipo' => 'personal']);
        $this->travel(1)->minutes();
        $this->post(route('register.complete'), $datos)->assertSessionHasErrors('codigo');
        $this->post(route('login.store'), ['email' => $email, 'password' => $password])->assertRedirectToRoute('dashboard');
        $this->get(route('dashboard'))->assertOk()->assertSee('Resumen de reportes de personal');
        $this->get(route('coordinacion.index'))->assertForbidden();
    }

    public function test_activacion_no_envia_codigos_para_correos_desconocidos_o_cuentas_activas(): void
    {
        config(['mail.default' => 'array']);
        $activa = $this->cuenta('tecnico');

        foreach ([$activa->email, 'no-precargado@outlook.com'] as $email) {
            $this->post(route('register.store'), ['email' => $email])->assertRedirectToRoute('register');
        }

        $this->assertCount(0, Mail::getSymfonyTransport()->messages());
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    public function test_los_resumenes_cuentan_solo_reportes_propios_u_ordenes_asignadas(): void
    {
        $personal = $this->cuenta('personal');
        $profesor = $this->cuenta('profesor');
        $tecnico = $this->cuenta('tecnico');
        $otroTecnico = $this->cuenta('tecnico');
        $categoria = CategoriaSolicitud::create(['nombre_categoria' => 'Instalaciones']);

        foreach ([[$personal, $tecnico, 'Reparar luminaria'], [$profesor, $otroTecnico, 'Reparar proyector']] as [$autor, $asignado, $descripcion]) {
            $reporte = Solicitud::create([
                'id_usuario' => $autor->id,
                'id_categoria' => $categoria->getKey(),
                'descripcion_falla' => $descripcion,
                'fecha_hallazgo' => now(),
                'estado' => 'en_proceso',
            ]);
            OrdenTrabajo::create([
                'id_solicitud' => $reporte->getKey(),
                'id_tecnico' => $asignado->id,
                'estado' => 'en_proceso',
            ]);
        }

        foreach ([$personal, $tecnico] as $usuario) {
            $this->actingAs($usuario)->get(route('dashboard'))->assertOk()
                ->assertSee('Reparar luminaria')->assertDontSee('Reparar proyector')
                ->assertViewHas('indicadores', fn (array $indicadores) => $indicadores[1][1] === 1);
        }
    }

    public function test_alumno_historico_no_puede_entrar_activarse_ni_asignarse(): void
    {
        config(['mail.default' => 'array']);
        $historico = $this->cuenta('alumno');
        $coordinadora = $this->cuenta('coordinador', User::CORREO_COORDINADORA);

        $this->post(route('login.store'), ['email' => $historico->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($historico)->get(route('dashboard'))->assertRedirectToRoute('login');

        $historico->estado_registro = 'pendiente';
        $historico->debe_cambiar_password = true;
        $historico->save();
        $this->post(route('register.store'), ['email' => $historico->email])->assertRedirectToRoute('register');
        $this->assertCount(0, Mail::getSymfonyTransport()->messages());
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $historico->email]);

        $this->actingAs($coordinadora)->get(route('coordinacion.registros'))->assertOk()
            ->assertDontSee('value="alumno"', false);
        $this->post(route('coordinacion.personal.store'), [
            'name' => 'Perfil retirado',
            'email' => 'perfil-retirado@example.com',
            'rol' => 'alumno',
        ])->assertSessionHasErrors('rol');
        $this->assertDatabaseMissing('users', ['email' => 'perfil-retirado@example.com']);
    }

    public function test_coordinacion_ve_las_incidencias_del_dia_local_y_los_accesos_predeterminados(): void
    {
        $this->travelTo(now('America/Mexico_City')->setTime(16, 0));
        $coordinadora = $this->cuenta('coordinador', User::CORREO_COORDINADORA);
        $categoria = CategoriaSolicitud::create(['nombre_categoria' => 'Instalaciones']);
        $inicio = now('America/Mexico_City')->startOfDay()->setTimezone(config('app.timezone'));

        foreach ([
            ['Incidencia dentro del día', $inicio],
            ['Incidencia del día anterior', $inicio->copy()->subSecond()],
        ] as [$descripcion, $fecha]) {
            $solicitud = new Solicitud([
                'id_usuario' => $coordinadora->id,
                'id_categoria' => $categoria->getKey(),
                'descripcion_falla' => $descripcion,
                'fecha_hallazgo' => $fecha,
            ]);
            $solicitud->created_at = $fecha;
            $solicitud->save();
        }

        $this->actingAs($coordinadora)->get(route('dashboard'))->assertOk()
            ->assertSee('Incidencias del día')
            ->assertSee('Incidencia dentro del día')
            ->assertDontSee('Incidencia del día anterior')
            ->assertViewHas('seleccion', [
                'coordinacion.inventario', 'coordinacion.cuadrillas', 'coordinacion.movimientos', 'reportes.create',
            ]);
    }

    private function cuenta(string $tipo, ?string $email = null): User
    {
        $usuario = User::factory()->create([
            'email' => $email ?? fake()->unique()->safeEmail(),
            'email_tipo' => $tipo,
            'estado_registro' => 'aprobado',
        ]);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre_rol' => ucfirst($tipo)]));

        return $usuario;
    }
}
