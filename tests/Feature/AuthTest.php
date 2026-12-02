<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\SendResetCode;
use App\Models\PasswordResetCode;
use App\Models\Rol;
use App\Models\User;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    private function crearUsuario(array $extra = []): User
    {
        $rol = Rol::firstOrCreate(['nombre' => 'Medico']);

        $user = (new User())->forceFill(array_merge([
            'nombre' => 'Usuario Ficticio',
            'correo' => 'ficticio@example.invalid',
            'password' => self::CLAVE,
            'rol_id' => $rol->id,
            'esta_activo' => true,
        ], $extra));
        $user->save();

        return $user;
    }

    private function login(string $correo, string $clave)
    {
        return $this->postJson('/api/auth/login', ['correo' => $correo, 'password' => $clave]);
    }

    public function test_login_correcto_devuelve_token(): void
    {
        $this->crearUsuario();
        $this->login('ficticio@example.invalid', self::CLAVE)
            ->assertOk()
            ->assertJsonPath('data.debe_cambiar_clave', false)
            ->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_mensaje_de_error_es_igual_para_correo_inexistente_y_clave_mala(): void
    {
        $this->crearUsuario();
        $a = $this->login('noexiste@example.invalid', 'x')->assertStatus(422)->json('errors.correo.0');
        $b = $this->login('ficticio@example.invalid', 'mala')->assertStatus(422)->json('errors.correo.0');
        $this->assertSame($a, $b);
    }

    public function test_cuenta_inactiva_recibe_el_mismo_mensaje(): void
    {
        $this->crearUsuario(['esta_activo' => false]);
        $r = $this->login('ficticio@example.invalid', self::CLAVE)->assertStatus(422);
        $this->assertStringNotContainsString('desactivada', (string) $r->json('errors.correo.0'));
    }

    public function test_bloqueo_tras_intentos_fallidos(): void
    {
        config(['seguridad.max_intentos' => 3]);
        $this->crearUsuario();

        foreach (range(1, 3) as $_) {
            $this->login('ficticio@example.invalid', 'mala')->assertStatus(422);
        }

        // Aun con la clave correcta, la cuenta esta bloqueada temporalmente.
        $this->login('ficticio@example.invalid', self::CLAVE)->assertStatus(422);

        User::where('correo', 'ficticio@example.invalid')->update(['bloqueado_hasta' => now()->subMinute()]);
        $this->login('ficticio@example.invalid', self::CLAVE)->assertOk();
    }

    public function test_token_expira_por_inactividad(): void
    {
        $this->crearUsuario();
        $token = $this->login('ficticio@example.invalid', self::CLAVE)->json('data.token');

        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
        // Token ya revocado
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/auth/logout')->assertUnauthorized();
    }

    public function test_token_inactivo_mas_alla_del_limite_es_rechazado(): void
    {
        $this->crearUsuario();
        $token = $this->login('ficticio@example.invalid', self::CLAVE)->json('data.token');

        \Laravel\Sanctum\PersonalAccessToken::query()->update(['last_used_at' => now()->subMinutes(30)]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/pacientes')->assertUnauthorized();
    }

    public function test_usuario_desactivado_pierde_acceso_con_token_existente(): void
    {
        $user = $this->crearUsuario();
        $token = $this->login('ficticio@example.invalid', self::CLAVE)->json('data.token');

        User::whereKey($user->id)->update(['esta_activo' => false]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/pacientes')->assertUnauthorized();
    }

    public function test_cambio_de_clave_obligatorio_bloquea_el_resto_de_la_api(): void
    {
        $this->crearUsuario(['debe_cambiar_clave' => true]);
        $r = $this->login('ficticio@example.invalid', self::CLAVE)->assertOk()
            ->assertJsonPath('data.debe_cambiar_clave', true);
        $token = $r->json('data.token');

        $this->withToken($token)->getJson('/api/pacientes')
            ->assertForbidden()->assertJsonPath('code', 'password_change_required');

        $this->withToken($token)->postJson('/api/auth/cambiar-password', [
            'password_actual' => self::CLAVE,
            'password' => 'NuevaClave456',
            'password_confirmation' => 'NuevaClave456',
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/especialidades')->assertOk();
    }

    public function test_cambio_de_clave_exige_politica(): void
    {
        $this->crearUsuario();
        $token = $this->login('ficticio@example.invalid', self::CLAVE)->json('data.token');

        $this->withToken($token)->postJson('/api/auth/cambiar-password', [
            'password_actual' => self::CLAVE,
            'password' => 'debil',
            'password_confirmation' => 'debil',
        ])->assertStatus(422);
    }

    public function test_recuperacion_no_revela_si_el_correo_existe_y_guarda_hash(): void
    {
        Mail::fake();
        $this->crearUsuario();

        $a = $this->postJson('/api/password/forgot', ['correo' => 'ficticio@example.invalid'])->assertOk()->json('message');
        $b = $this->postJson('/api/password/forgot', ['correo' => 'noexiste@example.invalid'])->assertOk()->json('message');
        $this->assertSame($a, $b);

        Mail::assertSent(SendResetCode::class, 1);
        $guardado = PasswordResetCode::first()->code;
        $this->assertTrue(Hash::isHashed($guardado));
    }

    public function test_otp_se_agota_tras_varios_intentos(): void
    {
        config(['seguridad.otp_max_intentos' => 2]);
        $this->crearUsuario();
        PasswordResetCode::create(['correo' => 'ficticio@example.invalid', 'code' => Hash::make('ABCD1234'), 'created_at' => now()]);

        foreach (range(1, 2) as $_) {
            $this->postJson('/api/password/validate', ['correo' => 'ficticio@example.invalid', 'code' => 'MALO0000'])->assertStatus(422);
        }
        // El codigo correcto ya no sirve: se agotaron los intentos.
        $this->postJson('/api/password/validate', ['correo' => 'ficticio@example.invalid', 'code' => 'ABCD1234'])->assertStatus(422);
    }

    public function test_reset_con_codigo_valido_cambia_clave_y_desbloquea(): void
    {
        $user = $this->crearUsuario(['bloqueado_hasta' => now()->addHour()]);
        PasswordResetCode::create(['correo' => 'ficticio@example.invalid', 'code' => Hash::make('ABCD1234'), 'created_at' => now()]);

        $this->postJson('/api/password/reset', [
            'correo' => 'ficticio@example.invalid', 'code' => 'abcd1234',
            'password' => 'OtraClave789', 'password_confirmation' => 'OtraClave789',
        ])->assertOk();

        $this->assertNull($user->fresh()->bloqueado_hasta);
        $this->login('ficticio@example.invalid', 'OtraClave789')->assertOk();
    }

    public function test_superadmin_seeder_sin_variables_no_crea_nada(): void
    {
        putenv('SUPERADMIN_EMAIL'); putenv('SUPERADMIN_PASSWORD');
        unset($_ENV['SUPERADMIN_EMAIL'], $_ENV['SUPERADMIN_PASSWORD'], $_SERVER['SUPERADMIN_EMAIL'], $_SERVER['SUPERADMIN_PASSWORD']);

        $this->seed(SuperAdminSeeder::class);
        $this->assertSame(0, User::count());
    }

    public function test_superadmin_seeder_es_idempotente_y_exige_cambio_de_clave(): void
    {
        $_ENV['SUPERADMIN_EMAIL'] = $_SERVER['SUPERADMIN_EMAIL'] = 'super@example.invalid';
        $_ENV['SUPERADMIN_PASSWORD'] = $_SERVER['SUPERADMIN_PASSWORD'] = 'Prueba-Segura-123!';
        putenv('SUPERADMIN_EMAIL=super@example.invalid');
        putenv('SUPERADMIN_PASSWORD=Prueba-Segura-123!');

        $this->seed(SuperAdminSeeder::class);
        $this->assertSame(1, User::count());
        $u = User::first();
        $this->assertTrue($u->debe_cambiar_clave);
        $this->assertSame('Superadmin', $u->rol->nombre);

        // Segunda ejecucion con otra clave: no sobrescribe la cuenta.
        $hash = $u->password;
        putenv('SUPERADMIN_PASSWORD=Otra-Clave-Distinta-9!');
        $_ENV['SUPERADMIN_PASSWORD'] = $_SERVER['SUPERADMIN_PASSWORD'] = 'Otra-Clave-Distinta-9!';
        $this->seed(SuperAdminSeeder::class);
        $this->assertSame(1, User::count());
        $this->assertSame($hash, $u->fresh()->password);

        putenv('SUPERADMIN_EMAIL'); putenv('SUPERADMIN_PASSWORD');
        unset($_ENV['SUPERADMIN_EMAIL'], $_ENV['SUPERADMIN_PASSWORD'], $_SERVER['SUPERADMIN_EMAIL'], $_SERVER['SUPERADMIN_PASSWORD']);
    }
}
