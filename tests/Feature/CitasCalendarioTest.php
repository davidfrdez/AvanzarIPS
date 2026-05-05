<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\Especialidad;
use App\Models\Paciente;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Verifica el endpoint GET /api/citas para el calendario del médico:
 *   ?mine=true       → solo las citas del médico autenticado.
 *   ?desde=&hasta=   → rango de fechas (mes del calendario).
 *   Combinaciones    → mine + rango.
 *
 * El response incluye paciente, medico y especialidad anidados, suficiente
 * para renderizar tarjetas/eventos de calendario sin llamadas extra.
 */
final class CitasCalendarioTest extends TestCase
{
    use RefreshDatabase;

    private User $medicoA;
    private User $medicoB;
    private Paciente $paciente;
    private Especialidad $especialidad;

    protected function setUp(): void
    {
        parent::setUp();

        $rol = Rol::create(['nombre' => 'Medico']);
        $permiso = Permiso::create(['nombre' => 'Ver Agenda', 'vista' => 'agenda.ver', 'descripcion' => 'Test']);
        $rol->permisos()->attach($permiso->id);

        $this->medicoA = User::create([
            'nombre' => 'Médico A', 'correo' => 'a@test.com',
            'password' => Hash::make('x'), 'rol_id' => $rol->id, 'esta_activo' => true,
        ]);
        $this->medicoB = User::create([
            'nombre' => 'Médico B', 'correo' => 'b@test.com',
            'password' => Hash::make('x'), 'rol_id' => $rol->id, 'esta_activo' => true,
        ]);

        $this->especialidad = Especialidad::create(['nombre' => 'Fisioterapia']);

        $this->paciente = Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => '900000123',
            'nombres' => 'Juan', 'apellidos' => 'Pérez',
            'fecha_nacimiento' => '1990-01-01', 'sexo' => 'M',
            'direccion' => 'Calle 1', 'barrio' => 'Centro',
            'telefono' => '300', 'eps' => 'SURA',
        ]);
    }

    private function crearCita(User $medico, string $programadaPara): Cita
    {
        return Cita::create([
            'paciente_id'     => $this->paciente->id,
            'medico_id'       => $medico->id,
            'especialidad_id' => $this->especialidad->id,
            'programada_para' => $programadaPara,
        ]);
    }

    /** ?mine=true devuelve solo las citas del médico autenticado */
    public function test_mine_devuelve_solo_citas_del_medico_autenticado(): void
    {
        Sanctum::actingAs($this->medicoA);

        $miCita    = $this->crearCita($this->medicoA, '2026-05-10 09:00:00');
        $citaAjena = $this->crearCita($this->medicoB, '2026-05-10 10:00:00');

        $res = $this->getJson('/api/citas?mine=true');

        $res->assertOk();
        $ids = collect($res->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($miCita->id));
        $this->assertFalse($ids->contains($citaAjena->id));
        $this->assertSame($this->medicoA->id, $res->json('meta.medico_id'));
        $this->assertTrue($res->json('meta.mine'));
    }

    /** ?desde=&hasta= filtra por rango (mes del calendario) */
    public function test_filtra_por_rango_de_fechas(): void
    {
        Sanctum::actingAs($this->medicoA);

        $this->crearCita($this->medicoA, '2026-04-30 09:00:00');  // fuera
        $citaMayo1  = $this->crearCita($this->medicoA, '2026-05-05 09:00:00');
        $citaMayo2  = $this->crearCita($this->medicoA, '2026-05-25 14:00:00');
        $this->crearCita($this->medicoA, '2026-06-01 09:00:00');  // fuera

        $res = $this->getJson('/api/citas?mine=true&desde=2026-05-01&hasta=2026-05-31 23:59:59');

        $res->assertOk();
        $ids = collect($res->json('data'))->pluck('id');
        $this->assertCount(2, $ids);
        $this->assertTrue($ids->contains($citaMayo1->id));
        $this->assertTrue($ids->contains($citaMayo2->id));
    }

    /** El response incluye paciente, medico y especialidad anidados (calendario-friendly) */
    public function test_response_incluye_relaciones_anidadas(): void
    {
        Sanctum::actingAs($this->medicoA);
        $this->crearCita($this->medicoA, '2026-05-10 09:00:00');

        $res = $this->getJson('/api/citas?mine=true');

        $res->assertOk()
            ->assertJsonPath('data.0.paciente.cedula', '900000123')
            ->assertJsonPath('data.0.especialidad.nombre', 'Fisioterapia')
            ->assertJsonPath('data.0.medico.nombre', 'Médico A');
    }

    /** Sin ?mine y sin ?medico_id devuelve todas (uso admin) */
    public function test_sin_filtros_devuelve_todas(): void
    {
        Sanctum::actingAs($this->medicoA);

        $this->crearCita($this->medicoA, '2026-05-10 09:00:00');
        $this->crearCita($this->medicoB, '2026-05-10 10:00:00');

        $res = $this->getJson('/api/citas');

        $res->assertOk();
        $this->assertCount(2, $res->json('data'));
    }

    /** ?medico_id=N filtra por ese ID específico */
    public function test_filtro_explicito_por_medico_id(): void
    {
        Sanctum::actingAs($this->medicoA);

        $this->crearCita($this->medicoA, '2026-05-10 09:00:00');
        $citaB = $this->crearCita($this->medicoB, '2026-05-10 10:00:00');

        $res = $this->getJson("/api/citas?medico_id={$this->medicoB->id}");

        $res->assertOk();
        $ids = collect($res->json('data'))->pluck('id');
        $this->assertCount(1, $ids);
        $this->assertTrue($ids->contains($citaB->id));
    }
}
