<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditoriaCambio;
use App\Models\Cie10;
use App\Models\HcDocumento;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\FormatosSeeder;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TiposDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** HC unica, documentos con formato versionado, firma sellada, inmutabilidad y aclaraciones (4a.4). Datos ficticios. */
class HistoriaClinicaTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    private Sede $sede;

    private Paciente $paciente;

    private User $medico;

    private int $cie10Id;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, TiposDocumentoSeeder::class, FormatosSeeder::class]);

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->paciente = $this->paciente('9800000001');
        $this->medico = $this->usuario('Medico', ['documento_identidad' => '1000000001', 'profesion' => 'Fisioterapeuta']);
        $this->cie10Id = Cie10::create(['codigo' => 'X000', 'descripcion' => 'Diagnostico ficticio de prueba', 'activo' => true])->id;
    }

    private function usuario(string $rol, array $extra = [], bool $conSede = true): User
    {
        $u = (new User())->forceFill($extra + [
            'nombre' => "Profesional ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => self::CLAVE, 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();
        if ($conSede) {
            $u->sedes()->sync([$this->sede->id]);
        }

        return $u;
    }

    private function paciente(string $cedula, bool $conIngreso = true): Paciente
    {
        $p = Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => $cedula, 'nombres' => 'Paciente', 'apellidos' => 'Ficticio',
            'fecha_nacimiento' => '2016-06-06', 'sexo' => 'F', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => $this->sede->id,
        ]);
        if ($conIngreso) {
            Ingreso::create(['paciente_id' => $p->id, 'fecha_ingreso' => now(), 'servicio_destino' => 'rehabilitacion']);
        }

        return $p;
    }

    private function contenidoCompleto(): array
    {
        return [
            'motivo' => ['motivo_consulta' => 'Motivo ficticio'],
            'anamnesis' => ['anamnesis' => 'Anamnesis ficticia'],
            'impresion' => ['diagnostico_principal' => $this->cie10Id],
            'origen' => ['origen' => 'Enfermedad general'],
            'conducta' => ['conducta' => 'Plan ficticio'],
        ];
    }

    private function url(string $resto = ''): string
    {
        return "/api/pacientes/{$this->paciente->id}{$resto}";
    }

    private function borrador(array $contenido = []): int
    {
        return $this->actingAs($this->medico, 'sanctum')
            ->postJson($this->url('/hc-documentos'), ['formato' => 'HC_INGRESO', 'contenido' => $contenido])
            ->assertCreated()->json('data.id');
    }

    public function test_borrador_abre_la_hc_unica_y_se_edita(): void
    {
        $id = $this->borrador(['motivo' => ['motivo_consulta' => 'Borrador ficticio']]);

        $this->assertSame(1, DB::table('historias_clinicas')->where('paciente_id', $this->paciente->id)->count());
        $this->putJson($this->url("/hc-documentos/{$id}"), ['contenido' => $this->contenidoCompleto()])
            ->assertOk()->assertJsonPath('data.estado', 'borrador')->assertJsonPath('data.formato_version', 1);

        // Segundo ingreso clinico: 409. La HC sigue siendo una.
        $this->postJson($this->url('/hc-documentos'), ['formato' => 'HC_INGRESO', 'contenido' => []])->assertStatus(409);
        $this->assertSame(1, DB::table('historias_clinicas')->count());
    }

    public function test_contenido_se_valida_contra_el_esquema(): void
    {
        $this->actingAs($this->medico, 'sanctum');
        $base = ['formato' => 'HC_INGRESO'];

        $this->postJson($this->url('/hc-documentos'), $base + ['contenido' => ['inventada' => ['x' => 'y']]])
            ->assertUnprocessable()->assertJsonValidationErrors('contenido.inventada');
        $this->postJson($this->url('/hc-documentos'), $base + ['contenido' => ['origen' => ['origen' => 'No existe']]])
            ->assertUnprocessable()->assertJsonValidationErrors('contenido.origen.origen');
        $this->postJson($this->url('/hc-documentos'), $base + ['contenido' => ['impresion' => ['diagnostico_principal' => 999999]]])
            ->assertUnprocessable()->assertJsonValidationErrors('contenido.impresion.diagnostico_principal');
    }

    public function test_firma_exige_campos_obligatorios_clave_y_datos_del_sello(): void
    {
        $id = $this->borrador(['motivo' => ['motivo_consulta' => 'Incompleto']]);

        $this->postJson($this->url("/hc-documentos/{$id}/firmar"), ['password' => self::CLAVE])
            ->assertUnprocessable()->assertJsonValidationErrors('contenido.conducta.conducta');

        $this->putJson($this->url("/hc-documentos/{$id}"), ['contenido' => $this->contenidoCompleto()])->assertOk();
        $this->postJson($this->url("/hc-documentos/{$id}/firmar"), ['password' => 'Incorrecta999'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertTrue(AuditoriaCambio::where('accion', 'FIRMA_FALLIDA')->where('registro_id', $id)->exists());

        // Sin documento/profesion no se puede sellar.
        $sinDatos = $this->usuario('Medico');
        $otro = $this->paciente('9800000002');
        $idOtro = $this->actingAs($sinDatos, 'sanctum')->postJson("/api/pacientes/{$otro->id}/hc-documentos", ['formato' => 'HC_INGRESO', 'contenido' => $this->contenidoCompleto()])
            ->assertCreated()->json('data.id');
        $this->postJson("/api/pacientes/{$otro->id}/hc-documentos/{$idOtro}/firmar", ['password' => self::CLAVE])
            ->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');
    }

    public function test_firma_sella_y_el_documento_queda_inmutable(): void
    {
        $id = $this->borrador($this->contenidoCompleto());

        $r = $this->postJson($this->url("/hc-documentos/{$id}/firmar"), ['password' => self::CLAVE])->assertOk();
        $r->assertJsonPath('data.estado', 'firmado')
            ->assertJsonPath('data.sello.documento', '1000000001')
            ->assertJsonPath('data.sello.profesion', 'Fisioterapeuta')
            ->assertJsonPath('data.integridad_valida', true);
        $this->assertTrue(AuditoriaCambio::where('accion', 'FIRMAR')->where('registro_id', $id)->exists());

        // Por API: no se edita ni se vuelve a firmar.
        $this->putJson($this->url("/hc-documentos/{$id}"), ['contenido' => []])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');
        $this->postJson($this->url("/hc-documentos/{$id}/firmar"), ['password' => self::CLAVE])->assertUnprocessable();

        // Por modelo: tampoco.
        $doc = HcDocumento::findOrFail($id);
        $this->expectException(\App\Exceptions\ReglaNegocioException::class);
        $doc->update(['contenido' => ['motivo' => ['motivo_consulta' => 'alterado']]]);
    }

    public function test_alteracion_directa_en_bd_se_detecta_y_los_triggers_la_bloquean(): void
    {
        $id = $this->borrador($this->contenidoCompleto());
        $this->postJson($this->url("/hc-documentos/{$id}/firmar"), ['password' => self::CLAVE])->assertOk();

        // Sin triggers: un UPDATE por SQL se detecta con el hash.
        DB::table('hc_documentos')->where('id', $id)->update(['contenido' => json_encode(['motivo' => ['motivo_consulta' => 'alterado']])]);
        $this->getJson($this->url("/hc-documentos/{$id}"))->assertOk()->assertJsonPath('data.integridad_valida', false);

        // Con triggers: el UPDATE se rechaza en la base de datos.
        Artisan::call('auditoria:proteger');
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('hc_documentos')->where('id', $id)->update(['contenido' => '{}']);
    }

    public function test_aclaracion_solo_sobre_firmados_y_firmada_por_su_autor(): void
    {
        $id = $this->borrador($this->contenidoCompleto());
        $this->postJson($this->url("/hc-documentos/{$id}/aclaraciones"), ['texto' => 'Aclaracion ficticia', 'password' => self::CLAVE])
            ->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');

        $this->postJson($this->url("/hc-documentos/{$id}/firmar"), ['password' => self::CLAVE])->assertOk();

        $colega = $this->usuario('Especialista', ['documento_identidad' => '1000000002', 'profesion' => 'Fisiatra']);
        $this->actingAs($colega, 'sanctum')
            ->postJson($this->url("/hc-documentos/{$id}/aclaraciones"), ['texto' => 'Aclaracion ficticia del colega', 'password' => self::CLAVE])
            ->assertCreated()->assertJsonPath('data.sello.documento', '1000000002');

        $this->getJson($this->url("/hc-documentos/{$id}"))->assertOk()->assertJsonCount(1, 'data.aclaraciones');
    }

    public function test_borrador_ajeno_no_se_ve_ni_se_edita(): void
    {
        $id = $this->borrador(['motivo' => ['motivo_consulta' => 'Privado']]);
        $colega = $this->usuario('Medico', ['documento_identidad' => '1000000003', 'profesion' => 'Terapeuta']);

        $this->actingAs($colega, 'sanctum');
        $this->getJson($this->url("/hc-documentos/{$id}"))->assertNotFound();
        $this->putJson($this->url("/hc-documentos/{$id}"), ['contenido' => []])->assertNotFound();
        $this->getJson($this->url('/historia-clinica'))->assertOk()->assertJsonCount(0, 'data.documentos');
    }

    public function test_separacion_de_funciones_y_alcance(): void
    {
        $this->borrador($this->contenidoCompleto());

        // Admision no lee ni escribe HC (PAC-06); tampoco el Superadmin por defecto.
        foreach (['Admision', 'Superadmin', 'Coordinador'] as $rol) {
            $u = $this->usuario($rol);
            $this->actingAs($u, 'sanctum')->getJson($this->url('/historia-clinica'))->assertForbidden();
            $this->postJson($this->url('/hc-documentos'), ['formato' => 'HC_INGRESO', 'contenido' => []])->assertForbidden();
        }

        // Profesional de otra sede: 404.
        $otraSede = Sede::create(['nombre' => 'Otra sede ficticia', 'codigo' => 'OS', 'activo' => true]);
        $ajeno = $this->usuario('Medico', [], false);
        $ajeno->sedes()->sync([$otraSede->id]);
        $this->actingAs($ajeno, 'sanctum')->getJson($this->url('/historia-clinica'))->assertNotFound();
    }

    public function test_lecturas_auditadas_y_auditoria_sin_contenido_clinico(): void
    {
        $id = $this->borrador($this->contenidoCompleto());
        $this->postJson($this->url("/hc-documentos/{$id}/firmar"), ['password' => self::CLAVE])->assertOk();
        $this->getJson($this->url("/hc-documentos/{$id}"))->assertOk();
        $this->getJson($this->url('/historia-clinica'))->assertOk()->assertJsonCount(1, 'data.documentos')
            ->assertJsonMissingPath('data.documentos.0.contenido');

        $this->assertTrue(AuditoriaCambio::where('accion', 'CONSULTAR')->where('nombre_tabla', 'hc_documentos')->where('paciente_id', $this->paciente->id)->exists());
        $this->assertTrue(AuditoriaCambio::where('accion', 'CONSULTAR')->where('nombre_tabla', 'historia_clinica')->exists());

        $detalles = AuditoriaCambio::pluck('detalles')->implode(' ');
        $this->assertStringNotContainsString('Anamnesis ficticia', $detalles);
        $this->assertStringNotContainsString('Plan ficticio', $detalles);
    }

    public function test_requiere_ingreso_administrativo(): void
    {
        $sinIngreso = $this->paciente('9800000009', false);
        $this->actingAs($this->medico, 'sanctum')
            ->postJson("/api/pacientes/{$sinIngreso->id}/hc-documentos", ['formato' => 'HC_INGRESO', 'contenido' => []])
            ->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');
    }

    public function test_formatos_versionados_publicacion_y_bloqueo(): void
    {
        $admin = $this->usuario('Administrador');
        $this->actingAs($admin, 'sanctum');

        $f = $this->postJson('/api/formatos', ['codigo' => 'NOTA_FICTICIA', 'nombre' => 'Nota ficticia', 'tipo_documento' => 'nota_ficticia'])
            ->assertCreated()->json('data.id');

        $this->postJson("/api/formatos/{$f}/versiones", ['esquema' => ['secciones' => []]])->assertUnprocessable()->assertJsonValidationErrors('esquema');
        $esquema = ['secciones' => [['clave' => 'nota', 'titulo' => 'Nota', 'campos' => [['clave' => 'texto', 'etiqueta' => 'Texto', 'tipo' => 'texto_largo', 'requerido' => true]]]]];
        $v = $this->postJson("/api/formatos/{$f}/versiones", ['esquema' => $esquema])->assertCreated()->assertJsonPath('data.version', 1)->json('data.id');
        $this->postJson("/api/formatos/{$f}/versiones", ['esquema' => $esquema])->assertStatus(409);

        // Sin version publicada no se puede usar.
        $this->actingAs($this->medico, 'sanctum')
            ->postJson($this->url('/hc-documentos'), ['formato' => 'NOTA_FICTICIA', 'contenido' => []])->assertUnprocessable();

        $this->actingAs($admin, 'sanctum')->postJson("/api/formatos/{$f}/versiones/{$v}/publicar")->assertOk()->assertJsonPath('data.estado', 'publicada');
        $this->putJson("/api/formatos/{$f}/versiones/{$v}", ['esquema' => $esquema])->assertUnprocessable();

        $this->actingAs($this->medico, 'sanctum')
            ->postJson($this->url('/hc-documentos'), ['formato' => 'NOTA_FICTICIA', 'contenido' => ['nota' => ['texto' => 'x']]])->assertCreated();

        // Admision no gestiona formatos.
        $this->actingAs($this->usuario('Admision'), 'sanctum')->postJson('/api/formatos', ['codigo' => 'X', 'nombre' => 'X', 'tipo_documento' => 'x'])->assertForbidden();
    }
}
