<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ReglaNegocioException;
use App\Models\AreaIntervencion;
use App\Models\AuditoriaCambio;
use App\Models\CanalAprendizaje;
use App\Models\Episodio;
use App\Models\Ingreso;
use App\Models\ModalidadHoras;
use App\Models\NivelFuncionalidad;
use App\Models\ObjetivoRehabilitacion;
use App\Models\Paciente;
use App\Models\Programa;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\CatalogosRehabilitacionSeeder;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Programa de rehabilitacion por paciente (4b.3): borrador, firma, versiones, inmutabilidad y PDF. Datos ficticios. */
class ProgramaTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    private Sede $sede;

    private Paciente $paciente;

    private Episodio $episodio;

    private User $medico;

    /** @var array<string, list<int>> codigo de area => ids de objetivos ficticios */
    private array $objetivos = [];

    private array $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, CatalogosRehabilitacionSeeder::class]);

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->medico = $this->usuario('Medico');
        [$this->paciente, $this->episodio] = $this->pacienteConEpisodio('9800000201', Episodio::SERVICIO_REHABILITACION);

        foreach (AreaIntervencion::all() as $area) {
            foreach (range(1, 5) as $n) {
                $this->objetivos[$area->codigo][] = ObjetivoRehabilitacion::create([
                    'area_id' => $area->id, 'codigo' => "9.{$n}", 'descripcion' => "Objetivo ficticio {$n} de {$area->codigo}", 'orden' => $n,
                ])->id;
            }
        }
        $canal = CanalAprendizaje::create(['nombre' => 'CANAL FICTICIO', 'descripcion' => 'Descripcion ficticia', 'orden' => 10]);

        $this->base = [
            'episodio_id' => $this->episodio->id,
            'modalidad_id' => ModalidadHoras::where('horas_mes', 40)->value('id'),
            'canal_id' => $canal->id,
            'nivel_funcionalidad_id' => NivelFuncionalidad::where('nombre', 'MEDIA')->value('id'),
            'objetivos' => [$this->objetivos['COGNITIVO'][0], $this->objetivos['COGNITIVO'][1], $this->objetivos['FISIOTERAPIA'][0]],
        ];
    }

    private function usuario(string $rol): User
    {
        $u = (new User())->forceFill([
            'nombre' => "Profesional ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => self::CLAVE, 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
            'documento_identidad' => '1000000201', 'profesion' => 'Terapeuta ocupacional',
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
        $i = Ingreso::create(['paciente_id' => $p->id, 'fecha_ingreso' => now(), 'servicio_destino' => $servicio, 'horas_ordenadas' => 40]);
        $e = Episodio::create(['paciente_id' => $p->id, 'ingreso_id' => $i->id, 'servicio' => $servicio, 'estado' => 'activo', 'abierto_at' => now()]);

        return [$p, $e];
    }

    private function url(string $resto = ''): string
    {
        return "/api/pacientes/{$this->paciente->id}/programas{$resto}";
    }

    private function crear(array $cambios = []): TestResponse
    {
        return $this->actingAs($this->medico, 'sanctum')->postJson($this->url(), $cambios + $this->base);
    }

    private function crearYFirmar(array $cambios = []): int
    {
        $id = $this->crear($cambios)->assertCreated()->json('data.id');
        $this->postJson($this->url("/{$id}/firmar"), ['password' => self::CLAVE])->assertOk();

        return $id;
    }

    public function test_borrador_se_crea_edita_y_firma_con_vigencia(): void
    {
        $r = $this->crear(['objetivos' => []])->assertCreated()
            ->assertJsonPath('data.estado', 'borrador')->assertJsonPath('data.version', 1);
        $id = $r->json('data.id');

        // Firmar sin objetivos: falta un dato obligatorio.
        $this->postJson($this->url("/{$id}/firmar"), ['password' => self::CLAVE])->assertUnprocessable()->assertJsonValidationErrors('objetivos');

        $this->putJson($this->url("/{$id}"), ['objetivos' => $this->base['objetivos'], 'observaciones' => 'Observacion ficticia'])->assertOk()
            ->assertJsonCount(3, 'data.objetivos')->assertJsonPath('data.objetivos.0.codigo', '9.1');

        $this->postJson($this->url("/{$id}/firmar"), ['password' => 'Incorrecta999'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue(AuditoriaCambio::where('accion', 'FIRMA_FALLIDA')->where('nombre_tabla', 'programas')->exists());

        $f = $this->postJson($this->url("/{$id}/firmar"), ['password' => self::CLAVE])->assertOk();
        $f->assertJsonPath('data.estado', 'vigente')
            ->assertJsonPath('data.vigente_desde', now()->toDateString())
            ->assertJsonPath('data.revisar_en', now()->addMonthsNoOverflow(6)->toDateString())
            ->assertJsonPath('data.resumen.modalidad.horas_mes', 40)
            ->assertJsonPath('data.sello.profesion', 'Terapeuta ocupacional')
            ->assertJsonPath('data.integridad_valida', true);
        $this->assertTrue(AuditoriaCambio::where('accion', 'FIRMAR')->where('nombre_tabla', 'programas')->where('registro_id', $id)->exists());
    }

    public function test_reglas_de_objetivos_y_catalogos(): void
    {
        // Mas de 4 en un area (parametro por defecto).
        $this->crear(['objetivos' => array_slice($this->objetivos['CONDUCTUAL'], 0, 5)])->assertUnprocessable()->assertJsonValidationErrors('objetivos');
        // Repetido.
        $o = $this->objetivos['COGNITIVO'][0];
        $this->crear(['objetivos' => [$o, $o]])->assertUnprocessable()->assertJsonValidationErrors('objetivos');
        // Inactivo.
        ObjetivoRehabilitacion::whereKey($o)->update(['activo' => false]);
        $this->crear(['objetivos' => [$o]])->assertUnprocessable()->assertJsonValidationErrors('objetivos');
        // Catalogo inactivo.
        CanalAprendizaje::whereKey($this->base['canal_id'])->update(['activo' => false]);
        $this->crear(['objetivos' => []])->assertUnprocessable()->assertJsonValidationErrors('canal_id');
        CanalAprendizaje::whereKey($this->base['canal_id'])->update(['activo' => true]);

        // Episodio de consulta externa: no aplica.
        [, $consulta] = $this->pacienteConEpisodio('9800000202', Episodio::SERVICIO_CONSULTA_EXTERNA);
        $this->crear(['episodio_id' => $consulta->id, 'objetivos' => []])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');

        // Un objetivo desactivado despues de escribir el borrador impide firmar.
        $id = $this->crear(['objetivos' => [$this->objetivos['FISIOTERAPIA'][1]]])->assertCreated()->json('data.id');
        ObjetivoRehabilitacion::whereKey($this->objetivos['FISIOTERAPIA'][1])->update(['activo' => false]);
        $this->postJson($this->url("/{$id}/firmar"), ['password' => self::CLAVE])->assertUnprocessable()->assertJsonValidationErrors('objetivos');
    }

    public function test_revision_crea_version_nueva_y_reemplaza_la_vigente(): void
    {
        $v1 = $this->crearYFirmar();

        // Un solo borrador por episodio.
        $v2 = $this->crear(['objetivos' => [$this->objetivos['OCUPACIONAL'][0]]])->assertCreated()
            ->assertJsonPath('data.version', 2)->assertJsonPath('data.programa_anterior_id', $v1)->json('data.id');
        $this->crear()->assertStatus(409);

        // El texto copiado no cambia si se edita el catalogo.
        ObjetivoRehabilitacion::whereKey($this->objetivos['COGNITIVO'][0])->update(['descripcion' => 'Texto ficticio editado']);
        $this->getJson($this->url("/{$v1}"))->assertJsonPath('data.objetivos.0.descripcion', 'Objetivo ficticio 1 de COGNITIVO')
            ->assertJsonPath('data.integridad_valida', true);

        $this->postJson($this->url("/{$v2}/firmar"), ['password' => self::CLAVE])->assertOk()->assertJsonPath('data.estado', 'vigente');
        $this->getJson($this->url("/{$v1}"))->assertJsonPath('data.estado', 'reemplazado')->assertJsonPath('data.integridad_valida', true);
        $this->assertSame(1, Programa::where('episodio_id', $this->episodio->id)->where('estado', 'vigente')->count());

        $lista = $this->getJson($this->url())->assertOk()->json('data');
        $this->assertSame([2, 1], array_column($lista, 'version'));
    }

    public function test_firmado_es_inmutable_en_api_modelo_y_bd(): void
    {
        $id = $this->crearYFirmar();

        $this->putJson($this->url("/{$id}"), ['observaciones' => 'Cambio'])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');
        $this->postJson($this->url("/{$id}/firmar"), ['password' => self::CLAVE])->assertUnprocessable();

        // Alterar el texto copiado en la BD invalida la integridad.
        DB::table('programa_objetivos')->where('programa_id', $id)->limit(1)->update(['descripcion' => 'Alterado']);
        $this->getJson($this->url("/{$id}"))->assertJsonPath('data.integridad_valida', false);

        // Con los triggers activos, la BD tambien lo impide.
        Artisan::call('auditoria:proteger');
        try {
            DB::table('programas')->where('id', $id)->update(['observaciones' => 'Directo']);
            $this->fail('El trigger debia bloquear el cambio.');
        } catch (\Illuminate\Database\QueryException) {
            $this->addToAssertionCount(1);
        }
        try {
            DB::table('programa_objetivos')->where('programa_id', $id)->delete();
            $this->fail('El trigger debia bloquear el borrado.');
        } catch (\Illuminate\Database\QueryException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(ReglaNegocioException::class);
        Programa::findOrFail($id)->delete();
    }

    public function test_pdf_solo_firmado_y_lectura_auditada(): void
    {
        $id = $this->crear()->assertCreated()->json('data.id');
        $this->get($this->url("/{$id}/pdf"))->assertNotFound();

        $this->postJson($this->url("/{$id}/firmar"), ['password' => self::CLAVE])->assertOk();
        $r = $this->get($this->url("/{$id}/pdf"))->assertOk();
        $this->assertSame('application/pdf', $r->headers->get('content-type'));        $this->assertStringNotContainsString('9800000201', (string) $r->headers->get('content-disposition'));

        $this->assertTrue(AuditoriaCambio::where('accion', 'CONSULTAR')->where('nombre_tabla', 'programas')
            ->where('paciente_id', $this->paciente->id)->exists());
    }

    public function test_permisos_borradores_ajenos_y_alcance(): void
    {
        $id = $this->crear()->assertCreated()->json('data.id');

        // Otro profesional no ve ni firma el borrador ajeno.
        $otro = $this->usuario('Medico');
        $this->actingAs($otro, 'sanctum')->getJson($this->url("/{$id}"))->assertNotFound();
        // Decision 48: sin asignacion hoy ni programa o valoracion propios, el paciente no esta a su cargo.
        $this->getJson($this->url())->assertNotFound();

        // Coordinador lee pero no escribe; Admision no lee.
        $this->postJson($this->url("/{$id}/firmar"), ['password' => self::CLAVE])->assertNotFound();
        $this->actingAs($this->medico, 'sanctum')->postJson($this->url("/{$id}/firmar"), ['password' => self::CLAVE])->assertOk();

        $coord = $this->usuario('Coordinador');
        $this->actingAs($coord, 'sanctum')->getJson($this->url("/{$id}"))->assertOk();
        $this->postJson($this->url(), $this->base)->assertForbidden();
        $this->actingAs($this->usuario('Admision'), 'sanctum')->getJson($this->url())->assertForbidden();

        // Profesional de otra sede: 404.
        $ajeno = $this->usuario('Medico');
        $ajeno->sedes()->sync([Sede::create(['nombre' => 'Otra sede ficticia', 'codigo' => 'OS', 'activo' => true])->id]);
        $this->actingAs($ajeno, 'sanctum')->getJson($this->url())->assertNotFound();
    }
}
