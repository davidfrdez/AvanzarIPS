<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditoriaCambio;
use App\Models\Autorizacion;
use App\Models\ProgramaObjetivo;
use App\Models\Sede;
use App\Models\Sesion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\EscenarioRehabilitacion;
use Tests\TestCase;

/**
 * Horas por paciente y mes, planilla mensual e indicadores (4c.4–4c.6). Hora realizada = sesion con evolucion
 * firmada (C4); sin porcentajes (C3); CUPS tal como esta en la autorizacion (N3). Datos ficticios.
 */
class ReporteHorasTest extends TestCase
{
    use EscenarioRehabilitacion;
    use RefreshDatabase;

    private User $facturacion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario(2); // miercoles de marzo 2027 desde el 10: 08:00 y 08:45
        $this->facturacion = $this->usuario('Facturacion');

        Autorizacion::create([
            'paciente_id' => $this->paciente->id, 'episodio_id' => $this->episodio->id, 'numero' => 'AUT-FICT-1',
            'horas_autorizadas' => 40, 'cups' => 'CUPS-FICT', 'vigencia_desde' => '2027-03-01', 'vigencia_hasta' => '2027-03-31',
            'estado' => Autorizacion::ACTIVA,
        ]);

        // Sesion 1: evolucion firmada. Sesion 2: no asistio.
        [$s1, $s2] = $this->sesionesDeHoy();
        $this->llegarYAsignar($s1, $this->medico);
        $this->actingAs($this->admision, 'sanctum')->postJson("/api/sesiones/{$s2->id}/no-asistio")->assertOk();
        Carbon::setTestNow('2027-03-10 08:30:00');
        $po = ProgramaObjetivo::where('programa_id', $this->programa->id)->orderBy('orden')->value('id');
        $e = $this->actingAs($this->medico, 'sanctum')->postJson("/api/sesiones/{$s1->id}/evoluciones", ['area_id' => $this->area->id])
            ->assertCreated()->json('data');
        $this->putJson("/api/evoluciones/{$e['id']}", ['version' => $e['version'], 'objetivos' => [[
            'programa_objetivo_id' => $po, 'apoyo' => 'Verbal (ficticio)', 'actividad' => 'Actividad ficticia', 'logro' => 'logra',
        ]]])->assertOk();
        $this->postJson("/api/evoluciones/{$e['id']}/firmar", ['password' => self::CLAVE])->assertOk();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_horas_del_mes_por_paciente(): void
    {
        $r = $this->actingAs($this->facturacion, 'sanctum')->getJson('/api/reportes/horas?anio=2027&mes=3')->assertOk();

        $this->assertCount(1, $r->json('data.filas'));
        $f = $r->json('data.filas.0');
        $this->assertSame(40, $f['horas_autorizadas']);
        $this->assertSame(8, $f['programadas']); // 4 miercoles x 2 sesiones, todas vigentes
        $this->assertSame(1, $f['realizadas']);
        $this->assertSame(1, $f['inasistencias']);
        $this->assertSame(['10' => 1], $f['por_dia']);
        $this->assertSame(['CUPS-FICT'], $f['cups']);
        $this->assertSame(['AUT-FICT-1'], $f['autorizaciones']);
        $this->assertSame('NUEVO', $f['novedad']);
        $this->assertArrayNotHasKey('porcentaje', $f);
        $this->assertSame(31, $r->json('data.dias_mes'));

        // Otro mes: sin sesiones ni autorizaciones.
        $this->getJson('/api/reportes/horas?anio=2027&mes=4')->assertOk()->assertJsonCount(0, 'data.filas');
    }

    public function test_alcance_por_sede_y_permisos(): void
    {
        $otra = Sede::create(['nombre' => 'Otra sede ficticia', 'codigo' => 'OS', 'activo' => true]);
        $ajeno = $this->usuario('Facturacion');
        $ajeno->sedes()->sync([$otra->id]);
        $this->actingAs($ajeno, 'sanctum')->getJson('/api/reportes/horas?anio=2027&mes=3')->assertOk()->assertJsonCount(0, 'data.filas');

        $this->actingAs($this->admision, 'sanctum')->getJson('/api/reportes/horas?anio=2027&mes=3')->assertForbidden();
        $this->actingAs($this->medico, 'sanctum')->getJson('/api/reportes/planilla?anio=2027&mes=3&formato=pdf')->assertForbidden();
    }

    public function test_planilla_excel_y_pdf_auditadas(): void
    {
        $x = $this->actingAs($this->facturacion, 'sanctum')->get('/api/reportes/planilla?anio=2027&mes=3&formato=xlsx')->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $x->headers->get('content-type'));
        $p = $this->get('/api/reportes/planilla?anio=2027&mes=3&formato=pdf')->assertOk();
        $this->assertSame('application/pdf', $p->headers->get('content-type'));

        $auditoria = AuditoriaCambio::where('accion', 'EXPORTAR')->get();
        $this->assertCount(2, $auditoria);
        $this->assertStringNotContainsString('Ficticio', json_encode($auditoria->pluck('detalles')->all()));
    }

    public function test_indicadores_solo_cifras_base(): void
    {
        $r = $this->actingAs($this->coordinador, 'sanctum')->getJson('/api/reportes/indicadores?desde=2027-03-01&hasta=2027-03-31')->assertOk();
        $this->assertSame(1, $r->json('data.rehabilitacion.evoluciones_firmadas'));
        $this->assertSame(1, $r->json('data.rehabilitacion.sesiones_por_estado.atendida'));
        $this->assertSame(1, $r->json('data.rehabilitacion.sesiones_por_estado.no_asistio'));
        $this->assertSame([['area' => $this->area->nombre, 'total' => 1]], $r->json('data.rehabilitacion.evoluciones_por_area'));
        $this->assertStringNotContainsString('"porcentaje', $r->getContent()); // ninguna clave de porcentaje (N4)

        $this->getJson('/api/reportes/indicadores?desde=2027-03-01&hasta=2027-03-31&profesional_id='.$this->medico2->id)
            ->assertJsonPath('data.rehabilitacion.evoluciones_firmadas', 0);
        $this->get('/api/reportes/indicadores/excel?desde=2027-03-01&hasta=2027-03-31')->assertOk();

        $dash = $this->getJson('/api/dashboard/metrics')->assertOk();
        $this->assertSame(1, $dash->json('data.bloques.rehabilitacion_hoy.atendida'));
        $this->assertSame(Sesion::ATENDIDA, Sesion::whereDate('fecha', '2027-03-10')->orderBy('hora_inicio')->first()->estado);
    }
}
