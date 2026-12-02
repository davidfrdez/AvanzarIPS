<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CitaConsulta;
use App\Models\ControlConsulta;
use App\Models\Episodio;
use App\Models\Formato;
use App\Models\FormatoVersion;
use App\Models\Ingreso;
use App\Models\OrdenPrograma;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\FormatosSeeder;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Consulta externa (4c.1–4c.3): citas con estados, consulta como documento de HC ligado a la cita, control sugerido
 * y orden de remision que abre el episodio de rehabilitacion. Formato de consulta FICTICIO (el real depende de N1).
 */
class ConsultaExternaTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    private Sede $sede;

    private User $admision;

    private User $especialista;

    private User $especialista2;

    private Paciente $paciente;

    private Episodio $episodio;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 07:00:00');
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, FormatosSeeder::class]);

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->admision = $this->usuario('Admision');
        $this->especialista = $this->usuario('Especialista', 'Especialista ficticio uno');
        $this->especialista2 = $this->usuario('Especialista', 'Especialista ficticio dos');

        $this->paciente = Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => '9800000501', 'nombres' => 'Paciente', 'apellidos' => 'Ficticio CE',
            'fecha_nacimiento' => '2015-05-05', 'sexo' => 'M', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => $this->sede->id,
        ]);
        $ingreso = Ingreso::create(['paciente_id' => $this->paciente->id, 'fecha_ingreso' => now(), 'servicio_destino' => Episodio::SERVICIO_CONSULTA_EXTERNA]);
        $this->episodio = Episodio::create([
            'paciente_id' => $this->paciente->id, 'ingreso_id' => $ingreso->id, 'servicio' => Episodio::SERVICIO_CONSULTA_EXTERNA,
            'estado' => Episodio::ESTADO_ACTIVO, 'abierto_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $rol, ?string $nombre = null, ?Sede $sede = null): User
    {
        $u = (new User())->forceFill([
            'nombre' => $nombre ?? "Usuario ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => self::CLAVE, 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
            'documento_identidad' => '1000000501', 'profesion' => 'Especialista ficticio',
        ]);
        $u->save();
        $u->sedes()->sync([($sede ?? $this->sede)->id]);

        return $u;
    }

    /** Publica un formato de consulta FICTICIO (el real llega con N1). */
    private function publicarFormatoFicticio(): void
    {
        FormatoVersion::create([
            'formato_id' => Formato::where('codigo', FormatosSeeder::CODIGO_CONSULTA_EXTERNA)->value('id'), 'version' => 1,
            'estado' => FormatoVersion::PUBLICADA, 'publicada_at' => now(),
            'esquema' => ['secciones' => [['clave' => 'nota', 'titulo' => 'Nota ficticia', 'campos' => [
                ['clave' => 'texto', 'etiqueta' => 'Texto ficticio', 'tipo' => 'texto_largo', 'requerido' => true],
            ]]]],
        ]);
    }

    private function programar(string $hora = '09:00', ?User $especialista = null, array $extra = [])
    {
        return $this->actingAs($this->admision, 'sanctum')->postJson("/api/pacientes/{$this->paciente->id}/citas-consulta", $extra + [
            'especialista_id' => ($especialista ?? $this->especialista)->id, 'fecha' => '2027-03-10', 'hora_inicio' => $hora,
        ]);
    }

    /** Programa, inicia, completa y firma la consulta; devuelve la cita. */
    private function consultaFirmada(): array
    {
        $this->publicarFormatoFicticio();
        $cita = $this->programar()->assertCreated()->json('data');
        $doc = $this->actingAs($this->especialista, 'sanctum')->postJson("/api/citas-consulta/{$cita['id']}/consulta")
            ->assertCreated()->json('data.hc_documento_id');
        $base = "/api/pacientes/{$this->paciente->id}/hc-documentos/{$doc}";
        $this->putJson($base, ['contenido' => ['nota' => ['texto' => 'Nota ficticia de consulta']]])->assertOk();
        $this->postJson("{$base}/firmar", ['password' => self::CLAVE])->assertOk();

        return $cita;
    }

    public function test_programar_valida_especialista_cruce_y_pasado(): void
    {
        $otraSede = Sede::create(['nombre' => 'Otra sede ficticia', 'codigo' => 'OS', 'activo' => true]);
        $ajeno = $this->usuario('Especialista', 'Especialista de otra sede', $otraSede);

        $this->programar('09:00', $ajeno)->assertStatus(422)->assertJsonValidationErrors('especialista_id');
        $this->programar('06:00')->assertStatus(422)->assertJsonValidationErrors('fecha');
        $c = $this->programar('09:00')->assertCreated()->assertJsonPath('data.estado', CitaConsulta::PROGRAMADA)
            ->assertJsonPath('data.hora_fin', '09:30:00');
        $this->programar('09:15')->assertStatus(422)->assertJsonValidationErrors('hora_inicio'); // mismo especialista y paciente
        $this->programar('09:30', $this->especialista2)->assertCreated(); // a continuacion, otro especialista

        // Un profesional de rehabilitacion no programa citas de consulta.
        $medico = $this->usuario('Medico');
        $this->actingAs($medico, 'sanctum')->postJson("/api/pacientes/{$this->paciente->id}/citas-consulta", [
            'especialista_id' => $this->especialista->id, 'fecha' => '2027-03-10', 'hora_inicio' => '11:00',
        ])->assertForbidden();

        $this->assertSame(1, CitaConsulta::whereKey($c->json('data.id'))->count());
    }

    public function test_estados_reprogramar_y_finales(): void
    {
        $id = $this->programar()->json('data.id');
        $this->postJson("/api/citas-consulta/{$id}/confirmar")->assertOk()->assertJsonPath('data.estado', CitaConsulta::CONFIRMADA);
        $r = $this->postJson("/api/citas-consulta/{$id}/reprogramar", ['fecha' => '2027-03-11', 'hora_inicio' => '10:00', 'motivo' => 'Solicitud ficticia'])
            ->assertCreated();
        $this->assertSame(CitaConsulta::REPROGRAMADA, $r->json('data.original.estado'));
        $nueva = $r->json('data.nueva.id');
        $this->assertSame($id, $r->json('data.nueva.reprogramada_de_id'));

        $this->postJson("/api/citas-consulta/{$id}/cancelar", ['motivo' => 'Ya cerrada'])->assertStatus(422);
        $this->postJson("/api/citas-consulta/{$nueva}/no-asistio")->assertStatus(422); // es futura
        $this->postJson("/api/citas-consulta/{$nueva}/cancelar", ['motivo' => 'Cancelacion ficticia'])->assertOk()
            ->assertJsonPath('data.estado', CitaConsulta::CANCELADA);
    }

    public function test_sin_formato_publicado_no_hay_consulta_y_no_se_crea_suelta(): void
    {
        $id = $this->programar()->json('data.id');
        $this->actingAs($this->especialista, 'sanctum')->postJson("/api/citas-consulta/{$id}/consulta")
            ->assertStatus(422)->assertJsonPath('message', 'El formato no tiene una version publicada.');

        $this->publicarFormatoFicticio();
        $this->postJson("/api/pacientes/{$this->paciente->id}/hc-documentos", [
            'formato' => FormatosSeeder::CODIGO_CONSULTA_EXTERNA, 'episodio_id' => $this->episodio->id, 'contenido' => [],
        ])->assertStatus(422);
    }

    public function test_el_especialista_solo_ve_y_atiende_sus_citas(): void
    {
        $this->publicarFormatoFicticio();
        $id = $this->programar()->json('data.id');

        $this->actingAs($this->especialista2, 'sanctum')->getJson('/api/citas-consulta')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson("/api/citas-consulta/{$id}/consulta")->assertNotFound();
        $this->actingAs($this->especialista, 'sanctum')->getJson('/api/citas-consulta')->assertOk()->assertJsonCount(1, 'data');

        Carbon::setTestNow('2027-03-09 07:00:00'); // el dia anterior
        $this->postJson("/api/citas-consulta/{$id}/consulta")->assertStatus(422);
    }

    public function test_firmar_la_consulta_atiende_la_cita_y_deja_control(): void
    {
        $cita = $this->consultaFirmada();
        $this->assertSame(CitaConsulta::ATENDIDA, CitaConsulta::find($cita['id'])->estado);

        $this->actingAs($this->especialista, 'sanctum')->postJson("/api/citas-consulta/{$cita['id']}/control", ['nota' => 'Control ficticio'])
            ->assertCreated()->assertJsonPath('data.estado', ControlConsulta::PENDIENTE);
        $control = ControlConsulta::where('cita_origen_id', $cita['id'])->firstOrFail();
        $this->assertSame('2027-06-10', $control->fecha_sugerida->toDateString()); // 3 meses por defecto
        $this->postJson("/api/citas-consulta/{$cita['id']}/control")->assertStatus(409);

        $lista = $this->actingAs($this->admision, 'sanctum')->getJson('/api/controles-consulta')->assertOk();
        $this->assertSame($control->id, $lista->json('data.0.id'));
        $this->assertFalse($lista->json('data.0.vencido'));

        Carbon::setTestNow('2027-06-11 07:00:00');
        $this->assertTrue($this->getJson('/api/controles-consulta')->json('data.0.vencido'));
        $this->postJson("/api/pacientes/{$this->paciente->id}/citas-consulta", [
            'especialista_id' => $this->especialista->id, 'fecha' => '2027-06-12', 'hora_inicio' => '08:00', 'control_id' => $control->id,
        ])->assertCreated();
        $this->assertSame(ControlConsulta::AGENDADO, $control->refresh()->estado);
        $this->getJson('/api/controles-consulta')->assertJsonCount(0, 'data');
    }

    public function test_orden_de_programa_abre_episodio_de_rehabilitacion_con_origen(): void
    {
        $id = $this->programar('10:00')->json('data.id');
        $this->actingAs($this->especialista, 'sanctum')->postJson("/api/citas-consulta/{$id}/ordenes-programa", ['horas_ordenadas' => 40])
            ->assertStatus(422); // sin consulta firmada

        $cita = $this->consultaFirmada();
        $orden = $this->actingAs($this->especialista, 'sanctum')->postJson("/api/citas-consulta/{$cita['id']}/ordenes-programa", [
            'horas_ordenadas' => 30, 'observaciones' => 'Orden ficticia',
        ])->assertCreated()->assertJsonPath('data.estado', OrdenPrograma::PENDIENTE)->json('data.id');

        $this->actingAs($this->especialista2, 'sanctum')->postJson("/api/ordenes-programa/{$orden}/anular", ['motivo' => 'Intento ajeno'])->assertForbidden();

        $this->actingAs($this->admision, 'sanctum')->getJson('/api/ordenes-programa')->assertOk()->assertJsonCount(1, 'data');
        $r = $this->postJson("/api/ordenes-programa/{$orden}/atender")->assertOk()->assertJsonPath('data.estado', OrdenPrograma::ATENDIDA);
        $destino = Episodio::findOrFail($r->json('data.episodio_destino_id'));
        $this->assertSame(Episodio::SERVICIO_REHABILITACION, $destino->servicio);
        $this->assertSame($this->episodio->id, $destino->origen_episodio_id);
        $this->postJson("/api/ordenes-programa/{$orden}/atender")->assertStatus(409);
    }
}
