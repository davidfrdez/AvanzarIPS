<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ReglaNegocioException;
use App\Models\AuditoriaCambio;
use App\Models\Evolucion;
use App\Models\ProgramaObjetivo;
use App\Models\Sesion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Concerns\EscenarioRehabilitacion;
use Tests\TestCase;

/** Evolucion por sesion (4b.6): ventana, objetivos del programa, repeticion, version, firma, anulacion y PDF. Ficticio. */
class EvolucionTest extends TestCase
{
    use EscenarioRehabilitacion;
    use RefreshDatabase;

    /** @var list<int> programa_objetivo_id del area COGNITIVO */
    private array $po = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario(3); // 08:00, 08:45 y 09:30
        $this->po = ProgramaObjetivo::where('programa_id', $this->programa->id)->orderBy('orden')->pluck('id')->all();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function crear(Sesion $s, ?User $como = null)
    {
        return $this->actingAs($como ?? $this->medico, 'sanctum')->postJson("/api/sesiones/{$s->id}/evoluciones", ['area_id' => $this->area->id]);
    }

    /** Escribe y firma una evolucion completa con los objetivos dados. */
    private function evolucionFirmada(Sesion $s, array $po): array
    {
        $e = $this->crear($s)->assertCreated()->json('data');
        $this->putJson("/api/evoluciones/{$e['id']}", ['version' => $e['version'], 'objetivos' => array_map(fn ($id) => [
            'programa_objetivo_id' => $id, 'apoyo' => 'Verbal (ficticio)', 'actividad' => 'Actividad ficticia', 'logro' => 'logra',
        ], $po)])->assertOk();

        return $this->postJson("/api/evoluciones/{$e['id']}/firmar", ['password' => self::CLAVE])->assertOk()->json('data');
    }

    public function test_ventana_asignacion_y_una_por_sesion(): void
    {
        [$s1] = $this->sesionesDeHoy();
        $this->llegarYAsignar($s1, $this->medico);

        $this->crear($s1)->assertStatus(422)->assertJsonPath('code', 'regla_negocio'); // 07:00, se habilita a las 08:30
        Carbon::setTestNow('2027-03-10 08:30:00');
        $this->crear($s1, $this->medico2)->assertStatus(404); // no esta a su cargo
        $this->crear($s1)->assertCreated()->assertJsonPath('data.estado', Evolucion::BORRADOR);
        $this->crear($s1)->assertStatus(409);
    }

    public function test_borrador_version_objetivos_y_firma_inmutable(): void
    {
        [$s1] = $this->sesionesDeHoy();
        $this->llegarYAsignar($s1, $this->medico);
        Carbon::setTestNow('2027-03-10 08:40:00');
        $e = $this->crear($s1)->assertCreated()->json('data');
        $this->assertCount(3, $e['objetivos_disponibles']);

        $url = "/api/evoluciones/{$e['id']}";
        $this->putJson($url, ['version' => 1, 'objetivos' => [['programa_objetivo_id' => $this->po[0], 'apoyo' => 'Fisico (ficticio)']]])->assertOk()->assertJsonPath('data.version', 2);
        $this->putJson($url, ['version' => 1, 'observaciones' => 'Otra pestana'])->assertStatus(409);
        $this->putJson($url, ['version' => 2, 'objetivos' => [['programa_objetivo_id' => 999999]]])->assertStatus(422);

        $this->postJson("{$url}/firmar", ['password' => self::CLAVE])->assertStatus(422)->assertJsonValidationErrors(['objetivos.0.actividad', 'objetivos.0.logro']);
        $this->putJson($url, ['version' => 2, 'sin_novedad' => true, 'objetivos' => [
            ['programa_objetivo_id' => $this->po[0], 'apoyo' => 'Fisico (ficticio)', 'actividad' => 'Encaje ficticio', 'logro' => 'no_logra'],
        ]])->assertOk();
        $this->postJson("{$url}/firmar", ['password' => 'incorrecta'])->assertStatus(422);
        $f = $this->postJson("{$url}/firmar", ['password' => self::CLAVE])->assertOk()->json('data');

        $this->assertSame(1, $f['numero_sesion']);
        $this->assertTrue($f['integridad_valida']);
        $this->assertSame(Sesion::ATENDIDA, Sesion::find($s1->id)->estado);
        $this->putJson($url, ['version' => 3, 'observaciones' => 'Cambio'])->assertStatus(422);

        $this->expectException(ReglaNegocioException::class);
        Evolucion::find($e['id'])->update(['observaciones' => 'Cambio directo']);
    }

    public function test_bd_bloquea_cambios_a_lo_firmado(): void
    {
        [$s1] = $this->sesionesDeHoy();
        $this->llegarYAsignar($s1, $this->medico);
        Carbon::setTestNow('2027-03-10 08:40:00');
        $f = $this->evolucionFirmada($s1, [$this->po[0]]);

        Artisan::call('auditoria:proteger');
        try {
            DB::table('evoluciones')->where('id', $f['id'])->update(['observaciones' => 'SQL directo']);
            $this->fail('El trigger debia impedir el cambio.');
        } catch (\Illuminate\Database\QueryException) {
            $this->assertNull(DB::table('evoluciones')->where('id', $f['id'])->value('observaciones'));
        }
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('evolucion_objetivos')->where('evolucion_id', $f['id'])->delete();
    }

    public function test_regla_de_repeticion_y_numero_de_sesion(): void
    {
        [$s1, $s2, $s3] = $this->sesionesDeHoy();
        foreach ([$s1, $s2, $s3] as $s) {
            $this->llegarYAsignar($s, $this->medico);
        }

        Carbon::setTestNow('2027-03-10 08:31:00');
        $this->assertSame(1, $this->evolucionFirmada($s1, [$this->po[0], $this->po[1]])['numero_sesion']);
        Carbon::setTestNow('2027-03-10 09:16:00');
        $this->assertSame(2, $this->evolucionFirmada($s2, [$this->po[0]])['numero_sesion']);

        // El objetivo 1 ya va en 2 sesiones seguidas (N6 = 2): bloqueado; el 2 no.
        Carbon::setTestNow('2027-03-10 10:01:00');
        $e = $this->crear($s3)->assertCreated()->json('data');
        $bloqueados = collect($e['objetivos_disponibles'])->where('bloqueado_por_repeticion', true)->pluck('programa_objetivo_id')->all();
        $this->assertSame([$this->po[0]], $bloqueados);

        $fila = fn ($id) => ['programa_objetivo_id' => $id, 'actividad' => 'Actividad ficticia', 'logro' => 'logra'];
        $this->putJson("/api/evoluciones/{$e['id']}", ['version' => 1, 'objetivos' => [$fila($this->po[0])]])->assertOk();
        $this->postJson("/api/evoluciones/{$e['id']}/firmar", ['password' => self::CLAVE])->assertStatus(422)->assertJsonValidationErrors('objetivos');
        $this->putJson("/api/evoluciones/{$e['id']}", ['version' => 2, 'objetivos' => [$fila($this->po[1])]])->assertOk();
        $this->assertSame(3, $this->postJson("/api/evoluciones/{$e['id']}/firmar", ['password' => self::CLAVE])->assertOk()->json('data.numero_sesion'));
    }

    public function test_anular_y_reescribir(): void
    {
        [$s1] = $this->sesionesDeHoy();
        $this->llegarYAsignar($s1, $this->medico);
        Carbon::setTestNow('2027-03-10 08:40:00');
        $f = $this->evolucionFirmada($s1, [$this->po[0]]);

        $this->postJson("/api/evoluciones/{$f['id']}/anular", ['motivo' => 'Paciente equivocado (ficticio)'])->assertStatus(422)->assertJsonValidationErrors('password');
        $this->actingAs($this->medico2, 'sanctum')->postJson("/api/evoluciones/{$f['id']}/anular", ['motivo' => 'Ajena', 'password' => self::CLAVE])->assertNotFound();
        $this->actingAs($this->medico, 'sanctum')->postJson("/api/evoluciones/{$f['id']}/anular", ['motivo' => 'Paciente equivocado (ficticio)', 'password' => self::CLAVE])
            ->assertOk()->assertJsonPath('data.estado', Evolucion::ANULADA);

        // La sesion no se reabre, pero admite otra evolucion; el consecutivo no se reutiliza.
        $this->assertSame(Sesion::ATENDIDA, Sesion::find($s1->id)->estado);
        $this->assertSame(2, $this->evolucionFirmada($s1, [$this->po[1]])['numero_sesion']);
        $this->assertSame(2, Evolucion::count());
    }

    public function test_pdf_lectura_auditada_y_borradores_ajenos(): void
    {
        [$s1] = $this->sesionesDeHoy();
        $this->llegarYAsignar($s1, $this->medico);
        Carbon::setTestNow('2027-03-10 08:40:00');
        $this->evolucionFirmada($s1, [$this->po[0]]);

        $coord = $this->actingAs($this->coordinador, 'sanctum');
        $r = $coord->get("/api/pacientes/{$this->paciente->id}/evoluciones/pdf?desde=2027-03-01&hasta=2027-03-31")->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('content-type'));
        $this->assertStringNotContainsString('9800000401', (string) $r->headers->get('content-disposition'));
        $coord->getJson("/api/pacientes/{$this->paciente->id}/evoluciones")->assertOk()->assertJsonCount(1, 'data');
        $this->assertTrue(AuditoriaCambio::where('accion', 'CONSULTAR')->where('nombre_tabla', 'evoluciones')->exists());

        $this->actingAs($this->admision, 'sanctum')->getJson("/api/pacientes/{$this->paciente->id}/evoluciones")->assertForbidden();
    }

    public function test_plantillas_con_campos(): void
    {
        $admin = $this->usuario('Administrador');
        $p = $this->actingAs($admin, 'sanctum')->postJson('/api/plantillas-evolucion', [
            'area_id' => $this->area->id, 'nombre' => 'Plantilla ficticia',
            'texto' => 'Se trabaja {{actividad}} con apoyo {{ apoyo }}; repite {{actividad}}.',
        ])->assertCreated()->json('data');
        $this->assertSame(['actividad', 'apoyo'], $p['campos']);

        $this->actingAs($this->medico, 'sanctum')->getJson('/api/plantillas-evolucion?area_id='.$this->area->id)->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->admision, 'sanctum')->postJson('/api/plantillas-evolucion', ['nombre' => 'X', 'texto' => 'Y'])->assertForbidden();
    }
}
