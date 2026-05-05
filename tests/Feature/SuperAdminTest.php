<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Paciente;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verifica que el rol SuperAdmin tenga bypass total de permisos.
 *
 * SuperAdmin existe para pruebas/desarrollo/demos: puede tocar cualquier
 * endpoint sin necesidad de tener el permiso explícito asignado.
 */
final class SuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();

        $rol = Rol::create(['nombre' => 'SuperAdmin']);

        $this->superadmin = User::create([
            'nombre'      => 'Super Test',
            'correo'      => 'super@test.com',
            'password'    => Hash::make('secret'),
            'rol_id'      => $rol->id,
            'esta_activo' => true,
        ]);
    }

    /** tienePermiso devuelve true para CUALQUIER permiso */
    public function test_super_admin_tiene_todos_los_permisos(): void
    {
        $permisosAleatorios = [
            'pacientes.crear',
            'pacientes.gestionar',
            'terapias.registrar',
            'terapias.retroactivo',
            'auditoria.ver',
            'reportes.generar-zip',
            'permiso.que.no.existe',
            'cualquier.cosa.inventada',
        ];

        foreach ($permisosAleatorios as $permiso) {
            $this->assertTrue(
                $this->superadmin->tienePermiso($permiso),
                "SuperAdmin debería tener permiso '{$permiso}'"
            );
        }
    }

    /** Puede acceder a endpoints administrativos sin permisos explícitos */
    public function test_super_admin_puede_dar_alta_y_reactivar_pacientes(): void
    {
        Sanctum::actingAs($this->superadmin);

        $paciente = Paciente::create([
            'tipo_documento' => 'CC',
            'cedula'         => '900000999',
            'nombres'        => 'Test',
            'apellidos'      => 'User',
            'fecha_nacimiento' => '1990-01-01',
            'sexo'           => 'M',
            'direccion'      => 'X',
            'barrio'         => 'Y',
            'telefono'       => '300',
            'eps'            => 'SURA',
            'esta_activo'    => true,
        ]);

        // PUT /alta sin asignar permiso pacientes.gestionar
        $this->putJson("/api/pacientes/{$paciente->id}/alta")
            ->assertOk()
            ->assertJsonPath('data.esta_activo', false);

        $this->putJson("/api/pacientes/{$paciente->id}/reactivar")
            ->assertOk()
            ->assertJsonPath('data.esta_activo', true);

        // DELETE también desactiva
        $this->deleteJson("/api/pacientes/{$paciente->id}")
            ->assertOk()
            ->assertJsonPath('data.esta_activo', false);
    }

    /** Puede consultar auditoría sin permiso auditoria.ver */
    public function test_super_admin_puede_ver_auditoria(): void
    {
        Sanctum::actingAs($this->superadmin);

        // No debe ser 403; cualquier 200/2xx es aceptable
        $this->getJson('/api/auditoria')
            ->assertSuccessful();
    }
}
