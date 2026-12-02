<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Support\CatalogoPermisos;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SuperAdminTemporalSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperAdminTemporalTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE_TEMP = 'Temporal-Prueba-123!';

    private function fijarEnv(?string $correo, ?string $clave, string $dias = '30'): void
    {
        foreach (['SUPERADMIN_TEMP_EMAIL' => $correo, 'SUPERADMIN_TEMP_PASSWORD' => $clave, 'SUPERADMIN_TEMP_DIAS' => $dias] as $k => $v) {
            if ($v === null) {
                putenv($k);
                unset($_ENV[$k], $_SERVER[$k]);
            } else {
                putenv("{$k}={$v}");
                $_ENV[$k] = $_SERVER[$k] = $v;
            }
        }
    }

    protected function tearDown(): void
    {
        $this->fijarEnv(null, null);
        parent::tearDown();
    }

    public function test_sin_variables_no_crea_nada(): void
    {
        $this->fijarEnv(null, null);
        $this->seed([RolesSeeder::class, SuperAdminTemporalSeeder::class]);
        $this->assertSame(0, User::count());
    }

    public function test_rechaza_clave_debil(): void
    {
        $this->fijarEnv('temp@example.invalid', 'debil');
        $this->seed([RolesSeeder::class, SuperAdminTemporalSeeder::class]);
        $this->assertSame(0, User::count());
    }

    public function test_cuenta_temporal_tiene_todos_los_permisos_y_puede_todo(): void
    {
        $this->fijarEnv('temp@example.invalid', self::CLAVE_TEMP);
        $this->seed([RolesSeeder::class, SuperAdminTemporalSeeder::class]);

        $user = User::where('correo', 'temp@example.invalid')->firstOrFail();
        $this->assertTrue($user->debe_cambiar_clave);
        $this->assertNotNull($user->acceso_expira_at);
        $this->assertSame(
            count(CatalogoPermisos::PERMISOS),
            $user->rol->permisos()->count(),
            'El rol temporal debe tener todos los permisos'
        );
        $this->assertSame('SuperadminTemporal', $user->rol->nombre);

        // Tras cambiar la clave puede usar rutas de cualquier area (clinica, auditoria, roles).
        $token = $this->postJson('/api/auth/login', ['correo' => 'temp@example.invalid', 'password' => self::CLAVE_TEMP])
            ->assertOk()->json('data.token');
        $this->withToken($token)->postJson('/api/auth/cambiar-password', [
            'password_actual' => self::CLAVE_TEMP,
            'password' => 'NuevaClaveTemporal9',
            'password_confirmation' => 'NuevaClaveTemporal9',
        ])->assertOk();

        $this->app['auth']->forgetGuards();
        foreach (['/api/auditoria', '/api/historias-ingreso', '/api/pacientes', '/api/usuarios', '/api/roles', '/api/permisos', '/api/terapias', '/api/citas'] as $ruta) {
            $r = $this->withToken($token)->getJson($ruta);
            $this->assertNotContains($r->getStatusCode(), [401, 403], "El acceso total fallo en {$ruta}");
        }
    }

    public function test_es_idempotente_y_no_sobrescribe(): void
    {
        $this->fijarEnv('temp@example.invalid', self::CLAVE_TEMP);
        $this->seed([RolesSeeder::class, SuperAdminTemporalSeeder::class]);
        $hash = User::first()->password;

        $this->fijarEnv('temp@example.invalid', 'Otra-Clave-Distinta-9!');
        $this->seed(SuperAdminTemporalSeeder::class);

        $this->assertSame(1, User::count());
        $this->assertSame($hash, User::first()->password);
    }

    public function test_vencida_la_cuenta_no_puede_iniciar_sesion_ni_usar_token(): void
    {
        $this->fijarEnv('temp@example.invalid', self::CLAVE_TEMP);
        $this->seed([RolesSeeder::class, SuperAdminTemporalSeeder::class]);
        $user = User::first();
        User::whereKey($user->id)->update(['debe_cambiar_clave' => false]);

        $token = $this->postJson('/api/auth/login', ['correo' => 'temp@example.invalid', 'password' => self::CLAVE_TEMP])
            ->assertOk()->json('data.token');

        User::whereKey($user->id)->update(['acceso_expira_at' => now()->subMinute()]);
        $this->app['auth']->forgetGuards();

        $this->withToken($token)->getJson('/api/auditoria')->assertUnauthorized();
        $this->postJson('/api/auth/login', ['correo' => 'temp@example.invalid', 'password' => self::CLAVE_TEMP])->assertStatus(422);
    }

    public function test_el_rol_temporal_recibe_permisos_nuevos_al_resembrar(): void
    {
        $this->fijarEnv('temp@example.invalid', self::CLAVE_TEMP);
        $this->seed([RolesSeeder::class, SuperAdminTemporalSeeder::class]);

        $rol = Rol::where('nombre', 'SuperadminTemporal')->first();
        $rol->permisos()->detach(Permiso::where('vista', 'auditoria.ver')->value('id'));
        $this->assertFalse($rol->permisos()->where('vista', 'auditoria.ver')->exists());

        $this->seed(\Database\Seeders\PermisoRolSeeder::class);
        $this->assertTrue($rol->permisos()->where('vista', 'auditoria.ver')->exists());
    }
}
