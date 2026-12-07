<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\BusinessRuleException;
use App\Exceptions\InvalidInstitutionalEmailException;
use App\Models\Rol;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthServiceTest extends TestCase
{
    use RefreshDatabase;

    protected AuthService $authService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->authService = app(AuthService::class);
    }

    public function test_validar_coincidencia_correo_rol_permite_alumno_con_correo_valido(): void
    {
        $valido = $this->authService->validarCoincidenciaCorreoRol(
            '0123456@alumno.uptex.edu.mx',
            'Alumno'
        );

        $this->assertTrue($valido);
    }

    public function test_validar_coincidencia_correo_rol_permite_profesor_con_correo_valido(): void
    {
        $valido = $this->authService->validarCoincidenciaCorreoRol(
            '12345678901@profesor.uptex.edu.mx',
            'Profesor'
        );

        $this->assertTrue($valido);
    }

    public function test_validar_coincidencia_correo_rol_permite_coordinador_con_correo_valido(): void
    {
        $valido = $this->authService->validarCoincidenciaCorreoRol(
            '1234567@coordinador.uptex.edu.mx',
            'Coordinador'
        );

        $this->assertTrue($valido);
    }

    public function test_validar_coincidencia_correo_rol_permite_tecnico_con_correo_valido(): void
    {
        $valido = $this->authService->validarCoincidenciaCorreoRol(
            '12345678@tecnico.uptex.edu.mx',
            'Técnico'
        );

        $this->assertTrue($valido);
    }

    public function test_validar_coincidencia_correo_rol_permite_almacen_con_correo_valido(): void
    {
        $valido = $this->authService->validarCoincidenciaCorreoRol(
            '123456789@almacen.uptex.edu.mx',
            'Almacén'
        );

        $this->assertTrue($valido);
    }

    public function test_validar_coincidencia_correo_rol_lanza_excepcion_si_alumno_intenta_rol_tecnico(): void
    {
        $this->expectException(InvalidInstitutionalEmailException::class);
        $this->expectExceptionMessage('Error, los datos ingresados no coinciden');

        // Regla: estudiante intentando ingresar como Técnico
        $this->authService->validarCoincidenciaCorreoRol(
            '1234567@alumno.uptex.edu.mx',
            'Técnico'
        );
    }

    public function test_validar_coincidencia_correo_rol_lanza_excepcion_con_correo_externo(): void
    {
        $this->expectException(InvalidInstitutionalEmailException::class);
        $this->expectExceptionMessage('Error, los datos ingresados no coinciden');

        $this->authService->validarCoincidenciaCorreoRol(
            'usuario.personal@gmail.com',
            'Alumno'
        );
    }

    public function test_el_correo_nuevo_requiere_siete_a_once_digitos_y_dominio_exacto(): void
    {
        foreach ([
            '123456@alumno.uptex.edu.mx',
            '123456789012@alumno.uptex.edu.mx',
            '12345a7@alumno.uptex.edu.mx',
            '1234567@alumno.uptex.edu.mx.ejemplo.com',
            'nombre.apellido@alumno.mx',
        ] as $email) {
            $this->assertNull($this->authService->obtenerTipoCuentaDesdeEmail($email));
        }
    }

    public function test_clara_puede_migrar_su_correo_sin_otorgar_acceso_a_otro_coordinador(): void
    {
        $email = '1234567@coordinador.uptex.edu.mx';
        config(['auth.correo_coordinadora' => $email]);

        $clara = User::factory()->create(['email' => $email, 'email_tipo' => 'coordinador']);
        $rol = Rol::create(['nombre_rol' => 'Coordinador']);
        $clara->roles()->attach($rol);
        $otra = User::factory()->create(['email' => '7654321@coordinador.uptex.edu.mx', 'email_tipo' => 'coordinador']);
        $otra->roles()->attach($rol);

        $this->assertFalse($clara->tieneAccesoPrivilegiadoRestringido());
        $this->assertTrue($otra->tieneAccesoPrivilegiadoRestringido());
        $this->assertNull($this->authService->obtenerTipoCuentaDesdeEmail('clara.ruiz@coordinador.mx'));
    }

    public function test_la_migracion_demo_conserva_el_id_y_la_password_y_el_correo_anterior_ya_no_entra(): void
    {
        $anterior = 'clara.ruiz@coordinador.mx';
        $clara = User::factory()->create(['email' => $anterior, 'email_tipo' => 'coordinador', 'password' => 'Prueba43!']);
        $clara->roles()->attach(Rol::create(['nombre_rol' => 'Coordinador']));
        $id = $clara->getKey();
        $hash = $clara->password;

        $migration = require database_path('migrations/2026_12_07_112305_migrar_correos_demo_a_matriculas.php');
        $migration->up();

        $clara->refresh();
        $this->assertSame($id, $clara->getKey());
        $this->assertSame($hash, $clara->password);
        $this->assertSame(User::CORREO_COORDINADORA, $clara->email);
        $this->assertSame($id, $this->authService->autenticar($clara->email, 'Prueba43!')['user']->getKey());

        $this->expectException(InvalidInstitutionalEmailException::class);
        $this->authService->autenticar($anterior, 'Prueba43!');
    }

    public function test_autenticar_exitoso_y_retorna_usuario_con_ruta_rbac(): void
    {
        $password = 'PasswordSeguro123!';
        $user = User::factory()->create([
            'email' => User::CORREO_COORDINADORA,
            'password' => $password,
            'email_tipo' => 'coordinador',
        ]);
        $rol = Rol::create(['nombre_rol' => 'Coordinador']);
        $user->roles()->attach($rol->id_rol);

        $resultado = $this->authService->autenticar(
            User::CORREO_COORDINADORA,
            $password,
            'Coordinador'
        );

        $this->assertSame($user->id, $resultado['user']->id);
        $this->assertStringContainsString('coordinacion', $resultado['redirect_url']);
        $this->assertSame('coordinador', $resultado['rol_activo']);
    }

    public function test_autenticar_falla_si_contrasena_es_incorrecta(): void
    {
        User::factory()->create([
            'email' => '9000010@profesor.uptex.edu.mx',
            'password' => 'claveCorrecta',
            'email_tipo' => 'profesor',
        ]);

        $this->expectException(BusinessRuleException::class);
        $this->expectExceptionMessage('Credenciales inválidas');

        $this->authService->autenticar(
            '9000010@profesor.uptex.edu.mx',
            'claveErronea',
            'Profesor'
        );
    }

    public function test_determinar_ruta_destino_rbac_para_cada_rol(): void
    {
        $alumno = User::factory()->create(['email_tipo' => 'alumno']);
        $tecnico = User::factory()->create(['email_tipo' => 'tecnico']);
        $almacen = User::factory()->create(['email_tipo' => 'almacen']);
        $coordinador = User::factory()->create(['email_tipo' => 'coordinador']);

        $this->assertStringContainsString('reportes', $this->authService->determinarRutaDestino($alumno, 'Alumno'));
        $this->assertStringContainsString('cuadrillas', $this->authService->determinarRutaDestino($tecnico, 'Técnico'));
        $this->assertStringContainsString('almacen', $this->authService->determinarRutaDestino($almacen, 'Almacén'));
        $this->assertStringContainsString('coordinacion', $this->authService->determinarRutaDestino($coordinador, 'Coordinador'));
    }
}
