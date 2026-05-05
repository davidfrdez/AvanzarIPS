<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Especialidad;
use App\Models\Objetivo;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verifica el filtrado de objetivos por especialidad (Sprint 0.5).
 *
 * Cumple los 5 escenarios de la sección "Verificación end-to-end" del roadmap:
 *   1. GET /api/objetivos sin filtro → todos.
 *   2. GET /api/objetivos?especialidad_id=N → solo los de N.
 *   3. POST /api/objetivos con especialidad_id → crea vinculado.
 *   4. GET /api/objetivos?especialidad_id=999 → array vacío.
 *   5. Listado expone especialidad_id en cada item.
 */
final class ObjetivoEspecialidadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Especialidad $fisio;
    private Especialidad $psico;

    protected function setUp(): void
    {
        parent::setUp();

        $rol = Rol::create(['nombre' => 'Administrador']);
        $permiso = Permiso::create([
            'nombre'      => 'Gestionar Objetivos',
            'vista'       => 'objetivos.gestionar',
            'descripcion' => 'Test',
        ]);
        $rol->permisos()->attach($permiso->id);

        $this->admin = User::create([
            'nombre'      => 'Admin',
            'correo'      => 'admin@test.com',
            'password'    => Hash::make('secret'),
            'rol_id'      => $rol->id,
            'esta_activo' => true,
        ]);

        $this->fisio = Especialidad::create(['nombre' => 'Fisioterapia']);
        $this->psico = Especialidad::create(['nombre' => 'Psicología']);
    }

    /** GET /objetivos sin filtro → devuelve todos */
    public function test_index_sin_filtro_devuelve_todos(): void
    {
        Sanctum::actingAs($this->admin);

        Objetivo::create(['nombre' => 'Marcha',     'especialidad_id' => $this->fisio->id]);
        Objetivo::create(['nombre' => 'Ansiedad',   'especialidad_id' => $this->psico->id]);
        Objetivo::create(['nombre' => 'General',    'especialidad_id' => null]);

        $res = $this->getJson('/api/objetivos');

        $res->assertOk();
        $this->assertCount(3, $res->json('data'));
    }

    /** GET /objetivos?especialidad_id=N → solo los de N */
    public function test_index_filtra_por_especialidad(): void
    {
        Sanctum::actingAs($this->admin);

        Objetivo::create(['nombre' => 'Marcha',   'especialidad_id' => $this->fisio->id]);
        Objetivo::create(['nombre' => 'Postura',  'especialidad_id' => $this->fisio->id]);
        Objetivo::create(['nombre' => 'Ansiedad', 'especialidad_id' => $this->psico->id]);

        $res = $this->getJson("/api/objetivos?especialidad_id={$this->fisio->id}");

        $res->assertOk();
        $nombres = collect($res->json('data'))->pluck('nombre')->all();
        $this->assertCount(2, $nombres);
        $this->assertContains('Marcha', $nombres);
        $this->assertContains('Postura', $nombres);
        $this->assertNotContains('Ansiedad', $nombres);
    }

    /** POST /objetivos con especialidad_id → crea vinculado */
    public function test_post_crea_objetivo_con_especialidad(): void
    {
        Sanctum::actingAs($this->admin);

        $res = $this->postJson('/api/objetivos', [
            'nombre'          => 'Equilibrio',
            'descripcion'     => 'Trabajo de equilibrio dinámico',
            'especialidad_id' => $this->fisio->id,
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('data.especialidad_id', $this->fisio->id);

        $this->assertDatabaseHas('objetivos', [
            'nombre'          => 'Equilibrio',
            'especialidad_id' => $this->fisio->id,
        ]);
    }

    /** POST /objetivos sin especialidad_id → crea como general (null) */
    public function test_post_sin_especialidad_crea_objetivo_general(): void
    {
        Sanctum::actingAs($this->admin);

        $res = $this->postJson('/api/objetivos', ['nombre' => 'General']);

        $res->assertStatus(201)
            ->assertJsonPath('data.especialidad_id', null);
    }

    /** PUT /objetivos/{id} cambia la especialidad (incluyendo a null) */
    public function test_put_actualiza_especialidad_y_puede_quitarla(): void
    {
        Sanctum::actingAs($this->admin);

        $obj = Objetivo::create(['nombre' => 'X', 'especialidad_id' => $this->fisio->id]);

        // Cambiar a otra especialidad
        $this->putJson("/api/objetivos/{$obj->id}", ['especialidad_id' => $this->psico->id])
            ->assertOk()
            ->assertJsonPath('data.especialidad_id', $this->psico->id);

        // Quitarla (a null)
        $this->putJson("/api/objetivos/{$obj->id}", ['especialidad_id' => null])
            ->assertOk()
            ->assertJsonPath('data.especialidad_id', null);
    }

    /** GET /objetivos?especialidad_id=999 → array vacío sin error */
    public function test_index_con_especialidad_inexistente_devuelve_vacio(): void
    {
        Sanctum::actingAs($this->admin);

        Objetivo::create(['nombre' => 'X', 'especialidad_id' => $this->fisio->id]);

        $res = $this->getJson('/api/objetivos?especialidad_id=99999');

        $res->assertOk();
        $this->assertCount(0, $res->json('data'));
    }

    /** especialidad_id inválido (no existe) → 422 al crear */
    public function test_post_con_especialidad_invalida_es_rechazado(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/objetivos', [
            'nombre'          => 'X',
            'especialidad_id' => 99999,
        ])->assertStatus(422);
    }

    /** El listado expone el objeto especialidad anidado cuando existe */
    public function test_listado_expone_objeto_especialidad(): void
    {
        Sanctum::actingAs($this->admin);

        Objetivo::create(['nombre' => 'X', 'especialidad_id' => $this->fisio->id]);

        $res = $this->getJson('/api/objetivos');

        $res->assertOk()
            ->assertJsonPath('data.0.especialidad.id', $this->fisio->id)
            ->assertJsonPath('data.0.especialidad.nombre', 'Fisioterapia');
    }
}
