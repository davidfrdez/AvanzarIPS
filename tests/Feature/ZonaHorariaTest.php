<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Feature\Concerns\EscenarioRehabilitacion;
use Tests\TestCase;

/**
 * Zona horaria de operacion (4c.0, decision 60, A18). Con UTC, a las 20:30 de Bogota ya seria "manana" y la ventana
 * de evolucion se calcularia 5 horas antes. Datos ficticios.
 */
class ZonaHorariaTest extends TestCase
{
    use EscenarioRehabilitacion;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_la_zona_por_defecto_es_bogota(): void
    {
        $this->assertSame('America/Bogota', config('app.timezone'));
        $this->assertSame('America/Bogota', date_default_timezone_get());
    }

    public function test_hoy_de_la_agenda_sigue_siendo_el_dia_local_en_la_noche(): void
    {
        $this->prepararEscenario(1); // miercoles 2027-03-10 a las 08:00 local
        Carbon::setTestNow(Carbon::parse('2027-03-10 20:30:00', 'America/Bogota')); // 01:30 UTC del dia 11

        $t = $this->actingAs($this->coordinador, 'sanctum')->getJson('/api/agenda/tablero')->assertOk();
        $this->assertSame('2027-03-10', $t->json('data.fecha'));
        $this->assertCount(1, $t->json('data.sesiones'));
    }

    public function test_la_ventana_de_evolucion_se_calcula_en_hora_local(): void
    {
        $this->prepararEscenario(1); // 08:00–08:45 local; se habilita a las 08:30 local
        [$s] = $this->sesionesDeHoy();
        $this->llegarYAsignar($s, $this->medico);

        $mia = $this->actingAs($this->medico, 'sanctum')->getJson('/api/agenda/mia')->assertOk();
        $this->assertSame('2027-03-10T08:30:00-05:00', $mia->json('data.sesiones.0.evolucion_habilitada_desde'));
        $this->assertFalse($mia->json('data.sesiones.0.evolucion_habilitada'));
    }
}
