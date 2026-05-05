<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Especialidad;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verifica que GET /api/medicos devuelve SOLO usuarios con rol = 'Medico'
 * y activos. Antes traía cualquier usuario con especialidad_id asignado
 * o rol que contuviera "medic"/"especialista", lo cual era demasiado laxo.
 */
final class MedicosListadoTest extends TestCase
{
    use RefreshDatabase;

    private User $autenticado;

    protected function setUp(): void
    {
        parent::setUp();

        // Usuario autenticado para acceder al endpoint
        $rolAdmin = Rol::create(['nombre' => 'Administrador']);
        $this->autenticado = User::create([
            'nombre' => 'Auth', 'correo' => 'auth@test.com',
            'password' => Hash::make('x'), 'rol_id' => $rolAdmin->id,
            'esta_activo' => true,
        ]);
    }

    private function rol(string $nombre): Rol
    {
        return Rol::firstOrCreate(['nombre' => $nombre]);
    }

    private function user(string $correo, string $rolNombre, bool $activo = true, ?int $especialidadId = null): User
    {
        return User::create([
            'nombre'          => "U $correo",
            'correo'          => $correo,
            'password'        => Hash::make('x'),
            'rol_id'          => $this->rol($rolNombre)->id,
            'especialidad_id' => $especialidadId,
            'esta_activo'     => $activo,
        ]);
    }

    /** Solo usuarios con rol = 'Medico' aparecen */
    public function test_devuelve_solo_usuarios_con_rol_medico(): void
    {
        Sanctum::actingAs($this->autenticado);

        $esp = Especialidad::create(['nombre' => 'Fisio'])->id;

        $medico       = $this->user('medico@test.com',       'Medico',         true, $esp);
        $recepcion    = $this->user('recepcion@test.com',    'Recepcionista', true, $esp); // tenía especialidad
        $coordinador  = $this->user('coord@test.com',        'Coordinador',    true);
        $superAdmin   = $this->user('super@test.com',        'SuperAdmin',     true);

        $res = $this->getJson('/api/medicos');

        $res->assertOk();
        $correos = collect($res->json('data'))->pluck('correo')->all();

        $this->assertContains('medico@test.com', $correos);
        $this->assertNotContains('recepcion@test.com', $correos);
        $this->assertNotContains('coord@test.com', $correos);
        $this->assertNotContains('super@test.com', $correos);
    }

    /** Médicos inactivos no aparecen */
    public function test_no_devuelve_medicos_inactivos(): void
    {
        Sanctum::actingAs($this->autenticado);

        $this->user('activo@test.com',    'Medico', true);
        $this->user('inactivo@test.com',  'Medico', false);

        $res = $this->getJson('/api/medicos');

        $correos = collect($res->json('data'))->pluck('correo')->all();
        $this->assertContains('activo@test.com', $correos);
        $this->assertNotContains('inactivo@test.com', $correos);
    }

    /** Cada item viene con rol y especialidad anidados */
    public function test_response_incluye_rol_y_especialidad(): void
    {
        Sanctum::actingAs($this->autenticado);

        $esp = Especialidad::create(['nombre' => 'Fonoaudiología'])->id;
        $this->user('m1@test.com', 'Medico', true, $esp);

        $res = $this->getJson('/api/medicos');

        $res->assertOk()
            ->assertJsonPath('data.0.rol.nombre', 'Medico')
            ->assertJsonPath('data.0.especialidad.nombre', 'Fonoaudiología');
    }
}
