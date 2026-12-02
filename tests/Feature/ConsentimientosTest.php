<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Adjunto;
use App\Models\AuditoriaCambio;
use App\Models\ConsentimientoFirmado;
use App\Models\ConsentimientoPlantilla;
use App\Models\Episodio;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\ConsentimientoPlantillasSeeder;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TiposDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Consentimientos (4a.5). Se usa una plantilla y un texto FICTICIOS de prueba: el sistema no trae textos (N10).
 */
class ConsentimientosTest extends TestCase
{
    use RefreshDatabase;

    private const TEXTO = 'TEXTO FICTICIO DE PRUEBA. No corresponde a ningun consentimiento real de la institucion.';

    private Sede $sede;

    private User $admision;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, TiposDocumentoSeeder::class, ConsentimientoPlantillasSeeder::class]);
        Storage::fake('local');

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->admision = $this->usuario('Admision');
        $this->admin = $this->usuario('Administrador');
    }

    private function usuario(string $rol): User
    {
        $u = (new User())->forceFill([
            'nombre' => "Usuario ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => 'ClaveSegura123', 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();
        $u->sedes()->sync([$this->sede->id]);

        return $u;
    }

    private function paciente(string $nacimiento, string $cedula, string $destino = 'rehabilitacion'): Paciente
    {
        $p = Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => $cedula, 'nombres' => 'Paciente', 'apellidos' => 'Ficticio',
            'fecha_nacimiento' => $nacimiento, 'sexo' => 'M', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => $this->sede->id,
        ]);
        $i = Ingreso::create(['paciente_id' => $p->id, 'fecha_ingreso' => now(), 'servicio_destino' => $destino]);
        foreach (Ingreso::serviciosDe($destino) as $s) {
            Episodio::create(['paciente_id' => $p->id, 'ingreso_id' => $i->id, 'servicio' => $s, 'estado' => 'activo', 'abierto_at' => now()]);
        }

        return $p;
    }

    private function publicarTexto(string $codigo = 'CONS_TRATAMIENTO'): void
    {
        $p = ConsentimientoPlantilla::where('codigo', $codigo)->value('id');
        $this->actingAs($this->admin, 'sanctum');
        $v = $this->postJson("/api/consentimiento-plantillas/{$p}/versiones", ['texto' => self::TEXTO])->assertCreated()->json('data.id');
        $this->postJson("/api/consentimiento-plantillas/{$p}/versiones/{$v}/publicar")->assertOk();
    }

    private function firmaPng(): string
    {
        $img = imagecreatetruecolor(300, 100);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        imageline($img, 10, 80, 290, 20, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function registrar(Paciente $p, array $datos)
    {
        return $this->actingAs($this->admision, 'sanctum')->postJson("/api/pacientes/{$p->id}/consentimientos", $datos + [
            'plantilla' => 'CONS_TRATAMIENTO', 'decision' => 'firma', 'firma_png' => $this->firmaPng(),
        ]);
    }

    public function test_plantillas_sembradas_sin_texto_no_se_pueden_firmar(): void
    {
        $this->assertSame(4, ConsentimientoPlantilla::count());
        $this->assertSame(0, DB::table('consentimiento_versiones')->count());

        $adulto = $this->paciente('1990-01-01', '9900000001');
        $this->registrar($adulto, ['firmante_tipo' => 'paciente'])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');
    }

    public function test_adulto_firma_se_guarda_cifrada_con_pdf_y_version(): void
    {
        $this->publicarTexto();
        $adulto = $this->paciente('1990-01-01', '9900000002');

        $r = $this->registrar($adulto, ['firmante_tipo' => 'paciente'])->assertCreated();
        $r->assertJsonPath('data.estado', 'firmado')->assertJsonPath('data.version', 1)
            ->assertJsonPath('data.firmante.documento', 'CC 9900000002')->assertJsonPath('data.tiene_pdf', true)
            ->assertJsonMissingPath('data.firma_imagen');

        $c = ConsentimientoFirmado::firstOrFail();
        $crudo = DB::table('consentimientos_firmados')->where('id', $c->id)->value('firma_imagen');
        $this->assertStringNotContainsString('iVBORw0KGgo', (string) $crudo, 'La firma debe quedar cifrada en la BD');
        $this->assertSame($c->texto_hash, hash('sha256', self::TEXTO));

        $adjunto = Adjunto::findOrFail($c->pdf_adjunto_id);
        Storage::disk('local')->assertExists($adjunto->ruta);
        $this->assertSame($c->pdf_hash, hash('sha256', Storage::disk('local')->get($adjunto->ruta)));

        $this->get("/api/pacientes/{$adulto->id}/consentimientos/{$c->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertTrue(AuditoriaCambio::where('nombre_tabla', 'consentimientos_firmados')->where('accion', 'CONSULTAR')->exists());

        // Segundo firmado vigente de la misma plantilla: 409.
        $this->registrar($adulto, ['firmante_tipo' => 'paciente'])->assertStatus(409);
    }

    public function test_menor_firma_su_responsable_firmante(): void
    {
        $this->publicarTexto();
        $menor = $this->paciente(now()->subYears(8)->toDateString(), '9900000003');
        $noFirmante = $menor->responsables()->create(['nombre' => 'Responsable ficticio dos', 'parentesco' => 'Tio', 'es_firmante' => false, 'activo' => true]);
        $firmante = $menor->responsables()->create(['nombre' => 'Responsable ficticio uno', 'parentesco' => 'Madre', 'tipo_documento' => 'CC', 'numero_documento' => '9900000099', 'es_firmante' => true, 'activo' => true]);

        $this->registrar($menor, ['firmante_tipo' => 'paciente'])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');
        $this->registrar($menor, ['firmante_tipo' => 'responsable', 'responsable_id' => $noFirmante->id])->assertUnprocessable();

        $this->registrar($menor, ['firmante_tipo' => 'responsable', 'responsable_id' => $firmante->id])->assertCreated()
            ->assertJsonPath('data.firmante.nombre', 'Responsable ficticio uno')
            ->assertJsonPath('data.firmante.parentesco', 'Madre')
            ->assertJsonPath('data.firmante.documento', 'CC 9900000099');

        // Responsable de otro paciente: no.
        $otro = $this->paciente('1990-01-01', '9900000004');
        $this->registrar($otro, ['firmante_tipo' => 'responsable', 'responsable_id' => $firmante->id])->assertUnprocessable();
    }

    public function test_no_firma_requiere_motivo_y_firma_invalida_se_rechaza(): void
    {
        $this->publicarTexto();
        $adulto = $this->paciente('1990-01-01', '9900000005');

        $this->registrar($adulto, ['firmante_tipo' => 'paciente', 'decision' => 'no_firma', 'firma_png' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('observacion');
        $this->registrar($adulto, ['firmante_tipo' => 'paciente', 'decision' => 'no_firma', 'firma_png' => null, 'observacion' => 'Motivo ficticio'])
            ->assertCreated()->assertJsonPath('data.estado', 'no_firmado');

        $this->registrar($adulto, ['firmante_tipo' => 'paciente', 'firma_png' => 'data:image/png;base64,'.base64_encode('no es png')])
            ->assertUnprocessable()->assertJsonValidationErrors('firma_png');
    }

    public function test_requiere_episodio_del_servicio_de_la_plantilla(): void
    {
        $this->publicarTexto();
        $this->publicarTexto('AUT_DATOS');
        $cex = $this->paciente('1990-01-01', '9900000006', 'consulta_externa');

        // El de tratamiento es de rehabilitacion.
        $this->registrar($cex, ['firmante_tipo' => 'paciente'])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');
        // La autorizacion de datos aplica a ambos servicios.
        $this->registrar($cex, ['firmante_tipo' => 'paciente', 'plantilla' => 'AUT_DATOS'])->assertCreated();

        $this->getJson("/api/pacientes/{$cex->id}/consentimientos")->assertOk()
            ->assertJsonCount(1, 'data.plantillas')->assertJsonPath('data.plantillas.0.codigo', 'AUT_DATOS');
    }

    public function test_revocacion_y_registro_inmutable(): void
    {
        $this->publicarTexto();
        $adulto = $this->paciente('1990-01-01', '9900000007');
        $id = $this->registrar($adulto, ['firmante_tipo' => 'paciente'])->assertCreated()->json('data.id');

        $this->postJson("/api/pacientes/{$adulto->id}/consentimientos/{$id}/revocar", ['motivo' => 'Revocacion ficticia'])
            ->assertOk()->assertJsonPath('data.estado', 'revocado');
        $this->postJson("/api/pacientes/{$adulto->id}/consentimientos/{$id}/revocar", ['motivo' => 'Otra vez'])->assertUnprocessable();

        // Tras revocar se puede firmar de nuevo; el historico queda.
        $this->registrar($adulto, ['firmante_tipo' => 'paciente'])->assertCreated();
        $this->assertSame(2, ConsentimientoFirmado::where('paciente_id', $adulto->id)->count());

        $this->expectException(\App\Exceptions\ReglaNegocioException::class);
        ConsentimientoFirmado::findOrFail($id)->update(['firmante_nombre' => 'Alterado']);
    }

    public function test_version_publicada_no_cambia_y_permisos(): void
    {
        $this->publicarTexto();
        $p = ConsentimientoPlantilla::where('codigo', 'CONS_TRATAMIENTO')->firstOrFail();
        $v = $p->versiones()->firstOrFail();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson("/api/consentimiento-plantillas/{$p->id}/versiones/{$v->id}", ['texto' => self::TEXTO.' cambio'])->assertUnprocessable();

        // Admision no gestiona textos; el medico consulta pero no registra.
        $this->actingAs($this->admision, 'sanctum')->postJson("/api/consentimiento-plantillas/{$p->id}/versiones", ['texto' => self::TEXTO])->assertForbidden();
        $adulto = $this->paciente('1990-01-01', '9900000008');
        $medico = $this->usuario('Medico');
        $this->actingAs($medico, 'sanctum')->getJson("/api/pacientes/{$adulto->id}/consentimientos")->assertOk();
        $this->postJson("/api/pacientes/{$adulto->id}/consentimientos", ['plantilla' => 'CONS_TRATAMIENTO', 'firmante_tipo' => 'paciente', 'decision' => 'no_firma'])->assertForbidden();
    }

    public function test_auditoria_sin_firma_ni_datos_del_firmante(): void
    {
        $this->publicarTexto();
        $adulto = $this->paciente('1990-01-01', '9900000009');
        $this->registrar($adulto, ['firmante_tipo' => 'paciente'])->assertCreated();

        $detalles = AuditoriaCambio::where('nombre_tabla', 'consentimientos_firmados')->pluck('detalles')->implode(' ');
        $this->assertStringContainsString('firma_imagen', $detalles);
        $this->assertStringNotContainsString('9900000009', $detalles);
        $this->assertStringNotContainsString('Paciente Ficticio', $detalles);
        $this->assertStringNotContainsString('iVBOR', $detalles);
    }
}
