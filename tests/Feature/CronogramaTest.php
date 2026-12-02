<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditoriaCambio;
use App\Models\Autorizacion;
use App\Models\Cronograma;
use App\Models\Episodio;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\Sesion;
use App\Models\User;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Autorizaciones de horas, cronograma mensual y sesiones (4b.4). Datos ficticios; hoy fijado en miercoles 2027-03-10. */
class CronogramaTest extends TestCase
{
    use RefreshDatabase;

    private Sede $sede;

    private Paciente $paciente;

    private Episodio $episodio;

    private User $coordinador;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 07:00:00');
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class]);

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->coordinador = $this->usuario('Coordinador', $this->sede);
        [$this->paciente, $this->episodio] = $this->pacienteConEpisodio('9800000301', Episodio::SERVICIO_REHABILITACION, $this->sede);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $rol, Sede $sede): User
    {
        $u = (new User())->forceFill([
            'nombre' => "Usuario ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => 'ClaveSegura123', 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();
        $u->sedes()->sync([$sede->id]);

        return $u;
    }

    private function pacienteConEpisodio(string $cedula, string $servicio, Sede $sede): array
    {
        $p = Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => $cedula, 'nombres' => 'Paciente', 'apellidos' => 'Ficticio',
            'fecha_nacimiento' => '2016-06-06', 'sexo' => 'F', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => $sede->id,
        ]);
        $i = Ingreso::create(['paciente_id' => $p->id, 'fecha_ingreso' => now(), 'servicio_destino' => $servicio, 'horas_ordenadas' => 40]);
        $e = Episodio::create(['paciente_id' => $p->id, 'ingreso_id' => $i->id, 'servicio' => $servicio, 'estado' => 'activo', 'abierto_at' => now()]);

        return [$p, $e];
    }

    private function crearCronograma(array $cambios = [], ?User $como = null): TestResponse
    {
        return $this->actingAs($como ?? $this->coordinador, 'sanctum')->postJson("/api/pacientes/{$this->paciente->id}/cronogramas", $cambios + [
            'episodio_id' => $this->episodio->id, 'anio' => 2027, 'mes' => 3,
            'dias' => ['L', 'X', 'V'], 'hora_inicio' => '08:00', 'sesiones_por_dia' => 2,
        ]);
    }

    public function test_genera_las_sesiones_del_mes_desde_hoy_y_no_duplica_el_mes(): void
    {
        $r = $this->crearCronograma()->assertCreated();

        // Desde el miercoles 10: L 15,22,29 / X 10,17,24,31 / V 12,19,26 = 10 dias x 2 sesiones.
        $this->assertSame(20, $r->json('data.resumen.sesiones_vigentes'));
        $primera = Sesion::orderBy('fecha')->orderBy('hora_inicio')->first();
        $this->assertSame('2027-03-10', $primera->fecha->toDateString());
        $this->assertSame(['08:00:00', '08:45:00'], [$primera->hora_inicio, $primera->hora_fin]);
        $this->assertSame(0, Sesion::whereDate('fecha', '<', '2027-03-10')->count());
        $this->assertTrue(AuditoriaCambio::where('nombre_tabla', 'sesiones')->where('accion', 'CREAR')->exists());

        $this->crearCronograma()->assertStatus(409);
        $this->crearCronograma(['anio' => 2027, 'mes' => 2])->assertStatus(422)->assertJsonValidationErrors('mes');
        $this->crearCronograma([], $this->usuario('Medico', $this->sede))->assertForbidden();
    }

    public function test_exige_episodio_abierto_de_rehabilitacion(): void
    {
        [, $consulta] = $this->pacienteConEpisodio('9800000302', Episodio::SERVICIO_CONSULTA_EXTERNA, $this->sede);
        $this->crearCronograma(['episodio_id' => $consulta->id])->assertStatus(422);
        $this->assertSame(0, Cronograma::count());
    }

    public function test_autorizacion_resumen_de_horas_y_anulacion(): void
    {
        $facturacion = $this->usuario('Facturacion', $this->sede);
        $base = "/api/pacientes/{$this->paciente->id}/autorizaciones";
        $cronogramaId = $this->crearCronograma()->json('data.id');

        $a = $this->actingAs($facturacion, 'sanctum')->postJson($base, [
            'episodio_id' => $this->episodio->id, 'numero' => 'AUT-FICT-1', 'horas_autorizadas' => 15,
            'vigencia_desde' => '2027-03-01', 'vigencia_hasta' => '2027-05-31',
        ])->assertCreated()->json('data');
        $this->actingAs($facturacion, 'sanctum')->postJson($base, [
            'episodio_id' => $this->episodio->id, 'numero' => 'AUT-FICT-1', 'horas_autorizadas' => 5,
            'vigencia_desde' => '2027-03-01', 'vigencia_hasta' => '2027-03-31',
        ])->assertStatus(422)->assertJsonValidationErrors('numero');

        $resumen = $this->actingAs($this->coordinador, 'sanctum')
            ->getJson("/api/pacientes/{$this->paciente->id}/cronogramas/{$cronogramaId}")->assertOk()->json('data.resumen');
        $this->assertSame(15, $resumen['horas_autorizadas_mes']);
        $this->assertTrue($resumen['excede_autorizacion']);

        $this->actingAs($facturacion, 'sanctum')->putJson("{$base}/{$a['id']}", ['vigencia_hasta' => '2027-02-01'])
            ->assertStatus(422)->assertJsonValidationErrors('vigencia_hasta');
        $this->actingAs($facturacion, 'sanctum')->postJson("{$base}/{$a['id']}/anular", ['motivo' => 'Error de digitacion ficticio'])->assertOk();
        $this->actingAs($facturacion, 'sanctum')->putJson("{$base}/{$a['id']}", ['horas_autorizadas' => 20])->assertStatus(422);
        $this->assertSame(Autorizacion::ANULADA, Autorizacion::find($a['id'])->estado);
    }

    public function test_regenerar_cancela_lo_futuro_y_genera_lo_nuevo(): void
    {
        $id = $this->crearCronograma()->json('data.id');

        $r = $this->actingAs($this->coordinador, 'sanctum')->putJson("/api/pacientes/{$this->paciente->id}/cronogramas/{$id}", [
            'dias' => ['L'], 'sesiones_por_dia' => 1,
        ])->assertOk();

        $this->assertSame(3, $r->json('data.resumen.sesiones_vigentes')); // lunes 15, 22 y 29
        $this->assertSame(20, Sesion::where('estado', Sesion::CANCELADA)->where('motivo', 'Cronograma regenerado')->count());
        $this->assertSame(23, Sesion::count(), 'Nada se borra.');
    }

    public function test_cancelar_reprogramar_y_agregar_sesion(): void
    {
        $id = $this->crearCronograma()->json('data.id');
        $sesiones = Sesion::orderBy('fecha')->orderBy('hora_inicio')->get();
        $como = $this->actingAs($this->coordinador, 'sanctum');

        $como->postJson("/api/sesiones/{$sesiones[0]->id}/cancelar", ['motivo' => 'Incapacidad ficticia'])->assertOk();
        $como->postJson("/api/sesiones/{$sesiones[0]->id}/cancelar", ['motivo' => 'Otra vez'])->assertStatus(422);

        // A una franja ocupada (la otra sesion del mismo dia): rechazado.
        $como->postJson("/api/sesiones/{$sesiones[2]->id}/reprogramar", [
            'fecha' => $sesiones[1]->fecha->toDateString(), 'hora_inicio' => '08:45', 'motivo' => 'Cambio ficticio',
        ])->assertStatus(422)->assertJsonValidationErrors('hora_inicio');

        $r = $como->postJson("/api/sesiones/{$sesiones[2]->id}/reprogramar", [
            'fecha' => '2027-03-11', 'hora_inicio' => '14:00', 'motivo' => 'Cambio ficticio',
        ])->assertCreated();
        $this->assertSame(Sesion::REPROGRAMADA, $r->json('data.original.estado'));
        $this->assertSame($sesiones[2]->id, $r->json('data.nueva.reprogramada_de_id'));

        $como->postJson("/api/sesiones/{$sesiones[2]->id}/reprogramar", [
            'fecha' => '2027-04-01', 'hora_inicio' => '10:00', 'motivo' => 'Otro mes',
        ])->assertStatus(422);

        $como->postJson("/api/pacientes/{$this->paciente->id}/cronogramas/{$id}/sesiones", ['fecha' => '2027-03-09', 'hora_inicio' => '10:00'])
            ->assertStatus(422)->assertJsonValidationErrors('fecha');
        $como->postJson("/api/pacientes/{$this->paciente->id}/cronogramas/{$id}/sesiones", ['fecha' => '2027-03-16', 'hora_inicio' => '10:00'])
            ->assertCreated();
    }

    public function test_alcance_por_sede_y_listado_del_mes(): void
    {
        $this->crearCronograma()->assertCreated();
        $otra = Sede::create(['nombre' => 'Otra sede ficticia', 'codigo' => 'OS', 'activo' => true]);
        $admisionOtra = $this->usuario('Admision', $otra);
        $admisionPropia = $this->usuario('Admision', $this->sede);

        $this->actingAs($admisionOtra, 'sanctum')->getJson("/api/pacientes/{$this->paciente->id}/cronogramas")->assertNotFound();
        $this->actingAs($admisionOtra, 'sanctum')->getJson('/api/cronogramas?anio=2027&mes=3')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($admisionPropia, 'sanctum')->getJson('/api/cronogramas?anio=2027&mes=3')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($admisionPropia, 'sanctum')->postJson("/api/sesiones/".Sesion::value('id').'/cancelar', ['motivo' => 'Sin permiso'])->assertForbidden();
    }

    public function test_carga_por_lote_es_todo_o_nada(): void
    {
        [$p2, $e2] = $this->pacienteConEpisodio('9800000303', Episodio::SERVICIO_REHABILITACION, $this->sede);
        [$p3, $e3] = $this->pacienteConEpisodio('9800000304', Episodio::SERVICIO_CONSULTA_EXTERNA, $this->sede);
        $fila = fn (Paciente $p, Episodio $e) => [
            'paciente_id' => $p->id, 'episodio_id' => $e->id, 'dias' => ['M', 'J'], 'hora_inicio' => '09:00', 'sesiones_por_dia' => 1,
        ];
        $como = $this->actingAs($this->coordinador, 'sanctum');

        $como->postJson('/api/cronogramas/lote', ['anio' => 2027, 'mes' => 3, 'items' => [$fila($p2, $e2), $fila($p3, $e3)]])
            ->assertStatus(422)->assertJsonValidationErrors('items.1');
        $this->assertSame(0, Cronograma::count());
        $this->assertSame(0, Sesion::count());

        $como->postJson('/api/cronogramas/lote', ['anio' => 2027, 'mes' => 3, 'items' => [$fila($p2, $e2), $fila($this->paciente, $this->episodio)]])
            ->assertCreated()->assertJsonCount(2, 'data');
        $this->assertSame(2, Cronograma::count());
    }
}
