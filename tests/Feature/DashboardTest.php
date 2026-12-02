<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class]);
    }

    private function usuario(string $rol, array $extra = []): User
    {
        $u = (new User())->forceFill($extra + [
            'nombre' => "Ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid', 'password' => 'ClaveSegura123',
            'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();

        return $u;
    }

    private function bloques(User $u): array
    {
        return array_keys($this->actingAs($u, 'sanctum')->getJson('/api/dashboard/metrics')->assertOk()->json('data.bloques') ?? []);
    }

    public function test_requiere_sesion(): void
    {
        $this->getJson('/api/dashboard/metrics')->assertUnauthorized();
    }

    public function test_cada_rol_ve_solo_los_bloques_de_sus_permisos(): void
    {
        $this->assertEqualsCanonicalizing(['usuarios', 'seguridad'], $this->bloques($this->usuario('Superadmin')));
        $this->assertNotContains('usuarios', $this->bloques($this->usuario('Medico')));
        $this->assertNotContains('seguridad', $this->bloques($this->usuario('Medico')));
        $this->assertContains('agenda', $this->bloques($this->usuario('Admision')));
    }

    public function test_conteos_de_usuarios_son_reales(): void
    {
        $admin = $this->usuario('Superadmin');
        $this->usuario('Medico', ['esta_activo' => false]);
        $this->usuario('Admision', ['bloqueado_hasta' => now()->addMinutes(10)]);

        $r = $this->actingAs($admin, 'sanctum')->getJson('/api/dashboard/metrics')->assertOk();

        $this->assertSame(2, $r->json('data.bloques.usuarios.activos'));
        $this->assertSame(1, $r->json('data.bloques.usuarios.inactivos'));
        $this->assertSame(1, $r->json('data.bloques.usuarios.bloqueados'));
    }

    public function test_sin_permisos_de_modulo_devuelve_bloques_vacios(): void
    {
        $rol = Rol::create(['nombre' => 'SinPermisosFicticio']);
        $u = (new User())->forceFill([
            'nombre' => 'Ficticio', 'correo' => 'vacio@example.invalid', 'password' => 'ClaveSegura123',
            'rol_id' => $rol->id, 'esta_activo' => true,
        ]);
        $u->save();

        $r = $this->actingAs($u, 'sanctum')->getJson('/api/dashboard/metrics')->assertOk();

        $this->assertSame([], $r->json('data.bloques'));
        $this->assertStringContainsString('"bloques":{}', $r->getContent()); // objeto, no lista
    }
}
