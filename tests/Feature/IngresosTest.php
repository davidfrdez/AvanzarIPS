<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Adjunto;
use App\Models\AuditoriaCambio;
use App\Models\Episodio;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\DocumentosIngresoSeeder;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TiposDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Ingreso administrativo, checklist con adjuntos y episodios (4a.3). Datos ficticios. */
class IngresosTest extends TestCase
{
    use RefreshDatabase;

    private Sede $sede;

    private Paciente $paciente;

    private User $admision;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, TiposDocumentoSeeder::class, DocumentosIngresoSeeder::class]);
        Storage::fake('local');

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->paciente = $this->paciente($this->sede, '9700000001');
        $this->admision = $this->usuario('Admision', [$this->sede]);
    }

    /** @param list<Sede> $sedes */
    private function usuario(string $rol, array $sedes = []): User
    {
        $u = (new User())->forceFill([
            'nombre' => "Ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => 'ClaveSegura123', 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();
        $u->sedes()->sync(array_map(fn (Sede $s) => $s->id, $sedes));

        return $u;
    }

    private function paciente(Sede $sede, string $cedula): Paciente
    {
        return Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => $cedula, 'nombres' => 'Paciente', 'apellidos' => 'Ficticio',
            'fecha_nacimiento' => '2015-03-03', 'sexo' => 'M', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => $sede->id,
        ]);
    }

    private function crearIngreso(string $destino = 'rehabilitacion', array $extra = [])
    {
        return $this->actingAs($this->admision, 'sanctum')->postJson("/api/pacientes/{$this->paciente->id}/ingreso", $extra + [
            'servicio_destino' => $destino, 'horas_ordenadas' => 52, 'usa_ruta' => true, 'jornada' => 'M', 'dias' => ['L', 'X', 'V'],
            'motivo_consulta' => 'Motivo ficticio',
        ]);
    }

    public function test_admision_crea_el_ingreso_con_checklist_y_episodio(): void
    {
        $r = $this->crearIngreso()->assertCreated();

        $r->assertJsonPath('data.servicio_destino', 'rehabilitacion')
            ->assertJsonPath('data.dias', ['L', 'X', 'V'])
            ->assertJsonCount(11, 'data.documentos')
            ->assertJsonPath('data.documentos.0.codigo', 'DOC_IDENTIDAD')
            ->assertJsonPath('data.documentos.0.estado', null)
            ->assertJsonCount(1, 'data.episodios')
            ->assertJsonPath('data.episodios.0.servicio', 'rehabilitacion')
            ->assertJsonPath('data.episodios.0.estado', 'activo');
    }

    public function test_destino_ambos_abre_dos_episodios_y_solo_hay_un_ingreso(): void
    {
        $this->crearIngreso('ambos')->assertCreated()->assertJsonCount(2, 'data.episodios');
        $this->crearIngreso('consulta_externa')->assertStatus(409);
    }

    public function test_validaciones_del_ingreso(): void
    {
        $this->crearIngreso('otro')->assertUnprocessable()->assertJsonValidationErrors('servicio_destino');
        $this->crearIngreso('rehabilitacion', ['jornada' => 'N', 'dias' => ['S']])
            ->assertUnprocessable()->assertJsonValidationErrors(['jornada', 'dias.0']);
        $this->crearIngreso('rehabilitacion', ['fecha_ingreso' => now()->addDay()->toDateTimeString()])
            ->assertUnprocessable()->assertJsonValidationErrors('fecha_ingreso');
    }

    public function test_el_destino_no_se_cambia_al_editar(): void
    {
        $this->crearIngreso()->assertCreated();

        $this->putJson("/api/pacientes/{$this->paciente->id}/ingreso", ['servicio_destino' => 'ambos'])
            ->assertUnprocessable()->assertJsonValidationErrors('servicio_destino');
        $this->putJson("/api/pacientes/{$this->paciente->id}/ingreso", ['horas_ordenadas' => 40])
            ->assertOk()->assertJsonPath('data.horas_ordenadas', 40);
    }

    public function test_checklist_y_adjunto_en_disco_privado_con_descarga(): void
    {
        $this->crearIngreso()->assertCreated();
        $base = "/api/pacientes/{$this->paciente->id}/ingreso/documentos";

        $this->putJson("{$base}/CARNET_EPS", ['estado' => 'NA'])->assertOk()->assertJsonPath('data.estado', 'NA');
        $this->putJson("{$base}/CARNET_EPS", ['estado' => 'TALVEZ'])->assertUnprocessable();
        $this->putJson("{$base}/NO_EXISTE", ['estado' => 'SI'])->assertNotFound();

        $archivo = UploadedFile::fake()->create('orden-ficticia.pdf', 50, 'application/pdf');
        $r = $this->post("{$base}/ORDEN_TRATAMIENTO/adjunto", ['archivo' => $archivo], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJsonPath('data.estado', 'SI')->assertJsonPath('data.adjunto.nombre', 'orden-ficticia.pdf');
        $this->assertArrayNotHasKey('ruta', $r->json('data.adjunto'));

        $adjunto = Adjunto::firstOrFail();
        Storage::disk('local')->assertExists($adjunto->ruta);
        $this->assertStringStartsWith('adjuntos/', $adjunto->ruta);
        $this->assertStringNotContainsString('orden-ficticia', $adjunto->ruta);
        $this->assertSame(64, strlen($adjunto->hash));

        $this->get("/api/pacientes/{$this->paciente->id}/adjuntos/{$adjunto->id}")->assertOk()->assertDownload('orden-ficticia.pdf');
        $this->assertTrue(AuditoriaCambio::where('nombre_tabla', 'adjuntos')->where('accion', 'CONSULTAR')->exists());

        // Tipo no permitido.
        $this->post("{$base}/FOTOGRAFIA/adjunto", ['archivo' => UploadedFile::fake()->create('x.exe', 5)], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])
            ->assertUnprocessable();
    }

    public function test_adjunto_de_otro_paciente_o_sede_no_se_descarga(): void
    {
        $this->crearIngreso()->assertCreated();
        $this->post("/api/pacientes/{$this->paciente->id}/ingreso/documentos/FOTOGRAFIA/adjunto",
            ['archivo' => UploadedFile::fake()->image('foto.png')], ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $adjunto = Adjunto::firstOrFail();

        $otro = $this->paciente($this->sede, '9700000002');
        $this->getJson("/api/pacientes/{$otro->id}/adjuntos/{$adjunto->id}")->assertNotFound();

        $otraSede = Sede::create(['nombre' => 'Otra sede ficticia', 'codigo' => 'OS', 'activo' => true]);
        $this->actingAs($this->usuario('Medico', [$otraSede]), 'sanctum')
            ->getJson("/api/pacientes/{$this->paciente->id}/adjuntos/{$adjunto->id}")->assertNotFound();
        $this->getJson("/api/pacientes/{$this->paciente->id}/ingreso")->assertNotFound();
    }

    public function test_cambio_de_servicio_con_episodios(): void
    {
        $this->crearIngreso('consulta_externa')->assertCreated();
        $url = "/api/pacientes/{$this->paciente->id}/episodios";
        $cex = Episodio::firstOrFail();

        // Ya hay un episodio abierto de consulta externa.
        $this->postJson($url, ['servicio' => 'consulta_externa'])->assertStatus(409);

        // PAC-05: pasa a rehabilitacion con origen en la consulta.
        $reh = $this->postJson($url, ['servicio' => 'rehabilitacion', 'origen_episodio_id' => $cex->id])
            ->assertCreated()->assertJsonPath('data.origen_episodio_id', $cex->id)->json('data.id');

        $this->putJson("{$url}/{$cex->id}", ['estado' => 'cerrado'])->assertUnprocessable()->assertJsonValidationErrors('motivo_cierre');
        $this->putJson("{$url}/{$cex->id}", ['estado' => 'cerrado', 'motivo_cierre' => 'Remitido a rehabilitacion'])
            ->assertOk()->assertJsonPath('data.estado', 'cerrado');
        $this->putJson("{$url}/{$cex->id}", ['estado' => 'activo'])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');

        $this->putJson("{$url}/{$reh}", ['estado' => 'en_pausa'])->assertOk()->assertJsonPath('data.estado', 'en_pausa');
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'data');

        // Origen de otro paciente: no se acepta.
        $otro = $this->paciente($this->sede, '9700000003');
        $this->postJson("/api/pacientes/{$otro->id}/ingreso", ['servicio_destino' => 'rehabilitacion'])->assertCreated();
        $this->postJson("/api/pacientes/{$otro->id}/episodios", ['servicio' => 'consulta_externa', 'origen_episodio_id' => $cex->id])
            ->assertUnprocessable();
    }

    public function test_episodio_requiere_ingreso_y_permisos(): void
    {
        $this->actingAs($this->admision, 'sanctum')
            ->postJson("/api/pacientes/{$this->paciente->id}/episodios", ['servicio' => 'rehabilitacion'])->assertUnprocessable();

        $medico = $this->usuario('Medico', [$this->sede]);
        $this->actingAs($medico, 'sanctum')->postJson("/api/pacientes/{$this->paciente->id}/ingreso", ['servicio_destino' => 'rehabilitacion'])->assertForbidden();
    }

    public function test_auditoria_del_ingreso_sin_datos_personales_ni_clinicos(): void
    {
        $this->crearIngreso('rehabilitacion', ['diagnostico_orden' => 'Diagnostico ficticio XYZ', 'ips_ordenadora' => 'IPS Ficticia'])->assertCreated();

        $detalles = AuditoriaCambio::whereIn('nombre_tabla', ['ingresos', 'episodios', 'ingreso_documentos'])->pluck('detalles')->implode(' ');
        $this->assertStringContainsString('servicio_destino', $detalles);
        $this->assertStringNotContainsString('Diagnostico ficticio', $detalles);
        $this->assertStringNotContainsString('Motivo ficticio', $detalles);
        $this->assertStringNotContainsString('IPS Ficticia', $detalles);
        $this->assertTrue(AuditoriaCambio::where('nombre_tabla', 'episodios')->where('paciente_id', $this->paciente->id)->exists());
    }
}
