<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ReglaNegocioException;
use App\Models\AuditoriaCambio;
use App\Models\EscalaAplicada;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use App\Support\WeeFim;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TiposDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Escala WeeFIM (4a.6): calculo en servidor, validacion, firma sellada, inmutabilidad, alcance y permisos. Datos ficticios. */
class EscalasTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    private Sede $sede;

    private Paciente $paciente;

    private User $medico;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, TiposDocumentoSeeder::class]);

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->paciente = $this->paciente('9800000101');
        $this->medico = $this->usuario('Medico', ['documento_identidad' => '1000000101', 'profesion' => 'Fisioterapeuta']);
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

    private function puntajes(int $valor): array
    {
        return array_fill_keys(array_keys(WeeFim::ITEMS), $valor);
    }

    private function cuerpo(array $puntajes, array $extra = []): array
    {
        return $extra + [
            'tipo' => 'weefim', 'fecha_aplicacion' => now()->toDateString(),
            'puntajes' => $puntajes, 'observaciones' => 'Observacion ficticia', 'password' => self::CLAVE,
        ];
    }

    private function url(?Paciente $p = null, string $resto = ''): string
    {
        return '/api/pacientes/'.($p ?? $this->paciente)->id.'/escalas'.$resto;
    }

    public function test_calculo_conocido(): void
    {
        $todo7 = WeeFim::calcular($this->puntajes(7));
        $this->assertSame(126, $todo7['total']);
        $this->assertSame(100.0, (float) $todo7['porcentaje']);
        $this->assertSame(91, $todo7['dom_motor']);
        $this->assertSame(35, $todo7['dom_cogn']);

        // Autocuidado 8x3=24, movilidad 5x4=20, cognicion 5x5=25 -> total 69.
        $mixto = [];
        foreach (WeeFim::ITEMS as $codigo => [$dominio]) {
            $mixto[$codigo] = ['autocuidado' => 3, 'movilidad' => 4, 'cognicion' => 5][$dominio];
        }
        $r = WeeFim::calcular($mixto);
        $this->assertSame(['autocuidado' => 24, 'movilidad' => 20, 'cognicion' => 25], $r['subtotales']);
        $this->assertSame(44, $r['dom_motor']);
        $this->assertSame(25, $r['dom_cogn']);
        $this->assertSame(69, $r['total']);
        $this->assertSame(54.76, (float) $r['porcentaje']);

        $this->assertSame(18, count(WeeFim::ITEMS));
    }

    public function test_registra_firmada_y_el_servidor_calcula(): void
    {
        $id = $this->actingAs($this->medico)
            ->postJson($this->url(), $this->cuerpo($this->puntajes(7), ['resultado' => ['total' => 1]]))
            ->assertCreated()
            ->assertJsonPath('data.resultado.total', 126)
            ->assertJsonPath('data.sello.profesion', 'Fisioterapeuta')
            ->assertJsonPath('data.integridad_valida', true)
            ->json('data.id');

        $this->assertTrue(AuditoriaCambio::where('accion', 'FIRMAR')->where('nombre_tabla', 'escalas_aplicadas')->where('registro_id', $id)->exists());

        $this->actingAs($this->medico)->getJson($this->url())->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.puntajes');
        $this->actingAs($this->medico)->getJson($this->url(null, "/{$id}"))->assertOk()
            ->assertJsonPath('data.puntajes.memoria', 7)->assertJsonPath('data.integridad_valida', true);

        $this->actingAs($this->medico)->getJson('/api/escalas/weefim/definicion')->assertOk()
            ->assertJsonPath('data.maximo_total', 126)->assertJsonCount(3, 'data.dominios');
    }

    public function test_validacion_de_puntajes(): void
    {
        $p = $this->puntajes(7);
        $p['memoria'] = 8;
        $p['bano'] = '5';
        unset($p['escaleras']);
        $p['inventado'] = 3;

        $this->actingAs($this->medico)->postJson($this->url(), $this->cuerpo($p))->assertUnprocessable()
            ->assertJsonValidationErrors(['puntajes.memoria', 'puntajes.bano', 'puntajes.escaleras', 'puntajes.inventado']);

        $this->actingAs($this->medico)->postJson($this->url(), $this->cuerpo($this->puntajes(0)))->assertUnprocessable();
        $this->actingAs($this->medico)
            ->postJson($this->url(), $this->cuerpo($this->puntajes(5), ['fecha_aplicacion' => now()->addDay()->toDateString()]))
            ->assertUnprocessable()->assertJsonValidationErrors(['fecha_aplicacion']);

        $this->assertSame(0, EscalaAplicada::count());
    }

    public function test_clave_incorrecta_se_audita_y_sin_sello_no_firma(): void
    {
        $this->actingAs($this->medico)->postJson($this->url(), $this->cuerpo($this->puntajes(5), ['password' => 'Incorrecta']))
            ->assertUnprocessable()->assertJsonValidationErrors(['password']);
        $this->assertTrue(AuditoriaCambio::where('accion', 'FIRMA_FALLIDA')->where('nombre_tabla', 'escalas_aplicadas')->exists());

        $sinDatos = $this->usuario('Medico');
        $this->actingAs($sinDatos)->postJson($this->url(), $this->cuerpo($this->puntajes(5)))
            ->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');

        $this->assertSame(0, EscalaAplicada::count());
    }

    public function test_requiere_ingreso_y_episodio_del_paciente(): void
    {
        $sinIngreso = $this->paciente('9800000102', false);
        $this->actingAs($this->medico)->postJson($this->url($sinIngreso), $this->cuerpo($this->puntajes(5)))
            ->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');

        $otro = $this->paciente('9800000103');
        $episodioAjeno = $otro->episodios()->create([
            'ingreso_id' => $otro->ingreso->id, 'servicio' => 'rehabilitacion', 'estado' => 'activo', 'abierto_at' => now(),
        ]);
        $this->actingAs($this->medico)->postJson($this->url(), $this->cuerpo($this->puntajes(5), ['episodio_id' => $episodioAjeno->id]))
            ->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');
    }

    public function test_inmutable_en_eloquent_y_en_bd(): void
    {
        $id = $this->actingAs($this->medico)->postJson($this->url(), $this->cuerpo($this->puntajes(4)))->assertCreated()->json('data.id');
        $escala = EscalaAplicada::findOrFail($id);

        try {
            $escala->update(['observaciones' => 'cambio']);
            $this->fail('Debio impedir la modificacion');
        } catch (ReglaNegocioException) {
        }
        try {
            $escala->delete();
            $this->fail('Debio impedir la eliminacion');
        } catch (ReglaNegocioException) {
        }

        // Alterar los datos por SQL rompe la integridad.
        DB::table('escalas_aplicadas')->where('id', $id)->update(['observaciones' => 'alterado']);
        $this->actingAs($this->medico)->getJson($this->url(null, "/{$id}"))->assertJsonPath('data.integridad_valida', false);

        Artisan::call('auditoria:proteger');
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('escalas_aplicadas')->where('id', $id)->delete();
    }

    public function test_permisos_alcance_y_auditoria_sin_puntajes(): void
    {
        $admision = $this->usuario('Admision');
        $this->actingAs($admision)->postJson($this->url(), $this->cuerpo($this->puntajes(5)))->assertForbidden();
        $this->actingAs($admision)->getJson($this->url())->assertForbidden();

        $fueraDeSede = $this->usuario('Medico', ['documento_identidad' => '1000000102', 'profesion' => 'Fisioterapeuta'], false);
        $this->actingAs($fueraDeSede)->postJson($this->url(), $this->cuerpo($this->puntajes(5)))->assertNotFound();
        $this->actingAs($fueraDeSede)->getJson($this->url())->assertNotFound();

        $id = $this->actingAs($this->medico)->postJson($this->url(), $this->cuerpo($this->puntajes(6)))->assertCreated()->json('data.id');
        $otro = $this->paciente('9800000104');
        $this->actingAs($this->medico)->getJson($this->url($otro, "/{$id}"))->assertNotFound();

        $this->actingAs($this->medico)->getJson($this->url())->assertOk();
        $this->assertTrue(AuditoriaCambio::where('accion', 'CONSULTAR')->where('nombre_tabla', 'escalas_aplicadas')->exists());

        $detalles = AuditoriaCambio::pluck('detalles')->implode(' ');
        $this->assertStringNotContainsString('Observacion ficticia', $detalles);
        $this->assertStringNotContainsString('"memoria"', $detalles);
    }
}
