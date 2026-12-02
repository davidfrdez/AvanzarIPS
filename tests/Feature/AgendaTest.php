<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Asignacion;
use App\Models\Sesion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\EscenarioRehabilitacion;
use Tests\TestCase;

/** Check-in, asignacion en vivo, agenda del profesional y alcance de la decision 48 (4b.5). Datos ficticios. */
class AgendaTest extends TestCase
{
    use EscenarioRehabilitacion;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_checkin_y_no_asistio(): void
    {
        [$s1, $s2] = $this->sesionesDeHoy();

        $this->actingAs($this->medico, 'sanctum')->postJson("/api/sesiones/{$s1->id}/checkin")->assertForbidden();
        $this->actingAs($this->admision, 'sanctum')->postJson("/api/sesiones/{$s1->id}/checkin")->assertOk()->assertJsonPath('data.estado', Sesion::PRESENTE);
        $this->postJson("/api/sesiones/{$s1->id}/checkin")->assertStatus(422);
        $this->assertNotNull(Sesion::find($s1->id)->llegada_at);

        $this->postJson("/api/sesiones/{$s2->id}/no-asistio", ['motivo' => 'Sin aviso (ficticio)'])->assertOk()->assertJsonPath('data.estado', Sesion::NO_ASISTIO);
        $futura = Sesion::whereDate('fecha', '2027-03-17')->first();
        $this->postJson("/api/sesiones/{$futura->id}/no-asistio")->assertStatus(422);
        $this->postJson("/api/sesiones/{$futura->id}/checkin")->assertStatus(422);
    }

    public function test_asignar_mover_y_retirar_se_ve_en_la_agenda_del_profesional(): void
    {
        [$s1] = $this->sesionesDeHoy();
        $coord = fn () => $this->actingAs($this->coordinador, 'sanctum');

        // Sin llegada no se asigna.
        $coord()->putJson("/api/sesiones/{$s1->id}/asignacion", ['profesional_id' => $this->medico->id])->assertStatus(422);

        $this->llegarYAsignar($s1, $this->medico, 'G1');
        $this->assertSame(Sesion::EN_CURSO, Sesion::find($s1->id)->estado);

        $mia = $this->actingAs($this->medico, 'sanctum')->getJson('/api/agenda/mia')->assertOk();
        $this->assertCount(1, $mia->json('data.sesiones'));
        $this->assertFalse($mia->json('data.sesiones.0.evolucion_habilitada'));
        $this->assertSame(20, $mia->json('data.intervalo_actualizacion_seg'));
        $version = $mia->json('data.version');
        $this->actingAs($this->medico2, 'sanctum')->getJson('/api/agenda/mia')->assertOk()->assertJsonCount(0, 'data.sesiones');

        // Mover en una accion: el primero deja de verlo y la version cambia.
        $coord()->putJson("/api/sesiones/{$s1->id}/asignacion", ['profesional_id' => $this->medico2->id, 'consultorio_id' => $this->consultorio->id])->assertOk();
        $this->assertNotSame($version, $this->actingAs($this->medico, 'sanctum')->getJson('/api/agenda/mia')->json('data.version'));
        $this->actingAs($this->medico, 'sanctum')->getJson('/api/agenda/mia')->assertJsonCount(0, 'data.sesiones');
        $this->actingAs($this->medico2, 'sanctum')->getJson('/api/agenda/mia')->assertJsonCount(1, 'data.sesiones');

        // Retirar: vuelve a presente, sin profesional; nada se borra.
        $coord()->postJson("/api/sesiones/{$s1->id}/retirar")->assertOk()->assertJsonPath('data.estado', Sesion::PRESENTE);
        $this->actingAs($this->medico2, 'sanctum')->getJson('/api/agenda/mia')->assertJsonCount(0, 'data.sesiones');
        $this->assertSame(1, Asignacion::count());

        // Profesional de otra sede o sin permiso de evolucion: rechazado.
        $coord()->putJson("/api/sesiones/{$s1->id}/asignacion", ['profesional_id' => $this->admision->id])->assertStatus(422)->assertJsonValidationErrors('profesional_id');
        $this->actingAs($this->medico, 'sanctum')->putJson("/api/sesiones/{$s1->id}/asignacion", ['profesional_id' => $this->medico->id])->assertForbidden();
    }

    public function test_tablero_ultimo_profesional_sugerencia_y_capacidad(): void
    {
        // Sesion pasada atendida por el profesional uno.
        $pasada = Sesion::create([
            'cronograma_id' => Sesion::value('cronograma_id'), 'paciente_id' => $this->paciente->id, 'episodio_id' => $this->episodio->id,
            'sede_id' => $this->sede->id, 'fecha' => '2027-03-03', 'hora_inicio' => '08:00:00', 'hora_fin' => '08:45:00', 'estado' => Sesion::ATENDIDA,
        ]);
        Asignacion::create(['sesion_id' => $pasada->id, 'profesional_id' => $this->medico->id]);

        [$s1] = $this->sesionesDeHoy();
        $this->actingAs($this->admision, 'sanctum')->postJson("/api/sesiones/{$s1->id}/checkin")->assertOk();

        $t = $this->actingAs($this->coordinador, 'sanctum')->getJson('/api/agenda/tablero')->assertOk();
        $fila = collect($t->json('data.sesiones'))->firstWhere('id', $s1->id);
        $this->assertSame($this->medico->id, $fila['ultimo_profesional']['id']);
        $this->assertSame($this->medico2->id, $fila['sugerencia']['id'], 'Sugiere otro profesional; no se aplica sola.');
        $this->assertSame(Sesion::PRESENTE, $fila['estado']);

        $r = $this->putJson("/api/sesiones/{$s1->id}/asignacion", ['profesional_id' => $this->medico2->id, 'consultorio_id' => $this->consultorio->id])->assertOk();
        $this->assertSame('bajo_minimo', $r->json('data.alertas.0.alerta'));
        $this->assertSame('bajo_minimo', $this->getJson('/api/agenda/tablero')->json('data.capacidad.0.alerta'));

        $this->getJson('/api/agenda/profesionales?sede_id='.$this->sede->id)->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_alcance_de_la_decision_48(): void
    {
        $url = "/api/pacientes/{$this->paciente->id}/programas";

        // El autor del programa lo ve; otro profesional de la sede, no, hasta que se le asigna hoy.
        $this->actingAs($this->medico, 'sanctum')->getJson($url)->assertOk();
        $this->actingAs($this->medico2, 'sanctum')->getJson($url)->assertNotFound();
        $this->actingAs($this->medico2, 'sanctum')->postJson($url, ['episodio_id' => $this->episodio->id])->assertNotFound();

        $this->llegarYAsignar($this->sesionesDeHoy()[0], $this->medico2);
        $this->actingAs($this->medico2, 'sanctum')->getJson($url)->assertOk();

        // Coordinador sigue por sede.
        $this->actingAs($this->coordinador, 'sanctum')->getJson($url)->assertOk();
    }
}
