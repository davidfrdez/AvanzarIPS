<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AreaIntervencion;
use App\Models\AuditoriaCambio;
use App\Models\Episodio;
use App\Models\HcDocumento;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\CatalogosRehabilitacionSeeder;
use Database\Seeders\FormatosSeeder;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TiposDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Valoracion inicial por area (4b.2, REH-01) sobre la HC de 4a. Datos ficticios. */
class ValoracionAreaTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    private Sede $sede;

    private Paciente $paciente;

    private User $medico;

    private Episodio $episodio;

    private int $cognitivo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, TiposDocumentoSeeder::class,
            CatalogosRehabilitacionSeeder::class, FormatosSeeder::class]);

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->medico = $this->usuario('Medico');
        [$this->paciente, $this->episodio] = $this->pacienteConEpisodio('9800000101', Episodio::SERVICIO_REHABILITACION);
        $this->cognitivo = (int) AreaIntervencion::where('codigo', 'COGNITIVO')->value('id');
    }

    private function usuario(string $rol): User
    {
        $u = (new User())->forceFill([
            'nombre' => "Profesional ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => self::CLAVE, 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
            'documento_identidad' => '1000000101', 'profesion' => 'Psicologia',
        ]);
        $u->save();
        $u->sedes()->sync([$this->sede->id]);

        return $u;
    }

    /** @return array{0: Paciente, 1: Episodio} */
    private function pacienteConEpisodio(string $cedula, string $servicio): array
    {
        $p = Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => $cedula, 'nombres' => 'Paciente', 'apellidos' => 'Ficticio',
            'fecha_nacimiento' => '2016-06-06', 'sexo' => 'F', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => $this->sede->id,
        ]);
        $i = Ingreso::create(['paciente_id' => $p->id, 'fecha_ingreso' => now(), 'servicio_destino' => $servicio]);
        $e = Episodio::create(['paciente_id' => $p->id, 'ingreso_id' => $i->id, 'servicio' => $servicio, 'estado' => 'activo', 'abierto_at' => now()]);

        return [$p, $e];
    }

    private function crear(array $extra = [], ?Paciente $paciente = null): \Illuminate\Testing\TestResponse
    {
        $paciente ??= $this->paciente;

        return $this->actingAs($this->medico, 'sanctum')->postJson("/api/pacientes/{$paciente->id}/hc-documentos", $extra + [
            'formato' => 'VALORACION_AREA', 'episodio_id' => $this->episodio->id, 'area_id' => $this->cognitivo,
            'contenido' => ['valoracion' => ['valoracion' => 'Valoracion ficticia del area']],
        ]);
    }

    public function test_valoracion_por_area_se_crea_firma_y_queda_en_la_hc(): void
    {
        $id = $this->crear()->assertCreated()
            ->assertJsonPath('data.tipo', 'valoracion_area')
            ->assertJsonPath('data.area.codigo', 'COGNITIVO')
            ->json('data.id');

        $url = "/api/pacientes/{$this->paciente->id}/hc-documentos/{$id}";
        $this->postJson("{$url}/firmar", ['password' => self::CLAVE])->assertOk()
            ->assertJsonPath('data.estado', 'firmado')
            ->assertJsonPath('data.integridad_valida', true);

        $indice = $this->getJson("/api/pacientes/{$this->paciente->id}/historia-clinica")->assertOk()->json('data.documentos');
        $this->assertSame('COGNITIVO', $indice[0]['area']['codigo']);
        $this->assertTrue(AuditoriaCambio::where('accion', 'FIRMAR')->where('nombre_tabla', 'hc_documentos')->where('registro_id', $id)->exists());

        // El area forma parte de la firma: alterarla en la BD invalida la integridad.
        $fisio = AreaIntervencion::where('codigo', 'FISIOTERAPIA')->value('id');
        DB::table('hc_documentos')->where('id', $id)->update(['area_id' => $fisio]);
        $this->getJson($url)->assertJsonPath('data.integridad_valida', false);
    }

    public function test_una_valoracion_por_area_y_episodio(): void
    {
        $this->crear()->assertCreated();
        $this->crear()->assertStatus(409)->assertJsonPath('code', 'regla_negocio');

        // Otra area del mismo episodio si se permite.
        $conductual = AreaIntervencion::where('codigo', 'CONDUCTUAL')->value('id');
        $this->crear(['area_id' => $conductual])->assertCreated();
        $this->assertSame(2, HcDocumento::where('tipo', 'valoracion_area')->count());
    }

    public function test_exige_area_activa_y_episodio_abierto_de_rehabilitacion(): void
    {
        $this->crear(['area_id' => null])->assertUnprocessable()->assertJsonValidationErrors('area_id');

        AreaIntervencion::whereKey($this->cognitivo)->update(['activo' => false]);
        $this->crear()->assertUnprocessable()->assertJsonValidationErrors('area_id');
        AreaIntervencion::whereKey($this->cognitivo)->update(['activo' => true]);

        $this->crear(['episodio_id' => null])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');

        [$otro, $episodioConsulta] = $this->pacienteConEpisodio('9800000102', Episodio::SERVICIO_CONSULTA_EXTERNA);
        $this->crear(['episodio_id' => $episodioConsulta->id], $otro)->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');

        // El ingreso clinico no acepta area.
        $this->actingAs($this->medico, 'sanctum')->postJson("/api/pacientes/{$this->paciente->id}/hc-documentos", [
            'formato' => 'HC_INGRESO', 'area_id' => $this->cognitivo, 'contenido' => [],
        ])->assertUnprocessable()->assertJsonValidationErrors('area_id');
    }

    public function test_firma_exige_el_texto_de_la_valoracion(): void
    {
        $id = $this->crear(['contenido' => ['observaciones' => ['observaciones' => 'Solo observaciones ficticias']]])->assertCreated()->json('data.id');

        $this->postJson("/api/pacientes/{$this->paciente->id}/hc-documentos/{$id}/firmar", ['password' => self::CLAVE])
            ->assertUnprocessable()->assertJsonValidationErrors('contenido.valoracion.valoracion');
    }

    public function test_separacion_de_funciones_y_alcance(): void
    {
        $this->actingAs($this->usuario('Admision'), 'sanctum')
            ->postJson("/api/pacientes/{$this->paciente->id}/hc-documentos", ['formato' => 'VALORACION_AREA', 'contenido' => []])
            ->assertForbidden();

        $otraSede = Sede::create(['nombre' => 'Otra sede ficticia', 'codigo' => 'OS', 'activo' => true]);
        $ajeno = $this->usuario('Medico');
        $ajeno->sedes()->sync([$otraSede->id]);
        $this->actingAs($ajeno, 'sanctum')
            ->postJson("/api/pacientes/{$this->paciente->id}/hc-documentos", ['formato' => 'VALORACION_AREA', 'contenido' => []])
            ->assertNotFound();
    }
}
