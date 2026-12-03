<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ReglaNegocioException;
use App\Mail\InvitacionPortal;
use App\Models\AuditoriaCambio;
use App\Models\CitaConsulta;
use App\Models\ConsentimientoFirmado;
use App\Models\ConsentimientoPlantilla;
use App\Models\ConsentimientoVersion;
use App\Models\Episodio;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\PortalAcceso;
use App\Models\Pqrs;
use App\Models\Responsable;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use App\Services\PqrsService;
use Carbon\CarbonImmutable;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Portal externo (Etapa 5, decision 69). Todos los datos son FICTICIOS: correos @example.invalid, documentos 98xxxx.
 */
class PortalTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    private const CLAVE_PORTAL = 'PortalFicticio9';

    private Sede $sede;

    private Sede $otraSede;

    private User $admision;

    private User $coordinador;

    private Paciente $menor;

    private Paciente $adulto;

    private Responsable $responsable;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2027-03-10 07:00:00'); // miercoles
        Mail::fake();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class]);

        $this->sede = Sede::create(['nombre' => 'Sede ficticia', 'codigo' => 'SF', 'activo' => true]);
        $this->otraSede = Sede::create(['nombre' => 'Otra sede ficticia', 'codigo' => 'OF', 'activo' => true]);
        $this->admision = $this->usuario('Admision');
        $this->coordinador = $this->usuario('Coordinador');

        $this->menor = $this->paciente('9800000601', '2018-01-01', null);
        $this->adulto = $this->paciente('9800000602', '1990-01-01', 'adulto.ficticio@example.invalid');
        $this->responsable = Responsable::create([
            'paciente_id' => $this->menor->id, 'nombre' => 'Responsable Ficticio', 'parentesco' => 'Madre',
            'tipo_documento' => 'CC', 'numero_documento' => '9800000699', 'telefono' => '3000000000',
            'correo' => 'responsable.ficticio@example.invalid', 'es_firmante' => true, 'activo' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function usuario(string $rol, ?Sede $sede = null): User
    {
        $u = (new User)->forceFill([
            'nombre' => "Usuario ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => self::CLAVE, 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();
        $u->sedes()->sync([($sede ?? $this->sede)->id]);

        return $u;
    }

    private function paciente(string $doc, string $nacimiento, ?string $correo, ?Sede $sede = null): Paciente
    {
        return Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => $doc, 'nombres' => 'Paciente', 'apellidos' => "Ficticio {$doc}",
            'fecha_nacimiento' => $nacimiento, 'sexo' => 'M', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => ($sede ?? $this->sede)->id, 'correo' => $correo,
        ]);
    }

    /** Invita y devuelve el codigo enviado por correo (capturado con Mail::fake). */
    private function invitar(Paciente $p, ?Responsable $r = null): string
    {
        $this->actingAs($this->admision)->postJson("/api/pacientes/{$p->id}/portal-accesos", ['responsable_id' => $r?->id])
            ->assertCreated()->assertJsonPath('codigo_enviado', true);
        $codigo = null;
        Mail::assertSent(InvitacionPortal::class, function (InvitacionPortal $m) use (&$codigo) {
            $codigo = $m->codigo;

            return true;
        });

        return (string) $codigo;
    }

    private function activar(string $correo, string $codigo): TestResponse
    {
        auth()->forgetGuards();

        return $this->postJson('/api/portal/activar', [
            'correo' => $correo, 'codigo' => $codigo, 'password' => self::CLAVE_PORTAL, 'password_confirmation' => self::CLAVE_PORTAL,
        ]);
    }

    private function usuarioPortal(string $correo): User
    {
        return User::where('correo', $correo)->firstOrFail();
    }

    public function test_admision_invita_al_responsable_y_este_activa_su_cuenta(): void
    {
        $codigo = $this->invitar($this->menor, $this->responsable);
        $u = $this->usuarioPortal('responsable.ficticio@example.invalid');
        $this->assertFalse((bool) $u->esta_activo);
        $this->assertSame('Portal', $u->rol->nombre);
        $this->assertSame(PortalAcceso::INVITADO, PortalAcceso::first()->estado);

        $this->activar('responsable.ficticio@example.invalid', 'MALCODIG')->assertStatus(422);
        $this->activar('responsable.ficticio@example.invalid', $codigo)->assertOk();

        $u->refresh();
        $this->assertTrue((bool) $u->esta_activo);
        $this->assertSame(PortalAcceso::ACTIVO, PortalAcceso::first()->estado);
        // El codigo es de un solo uso.
        $this->activar('responsable.ficticio@example.invalid', $codigo)->assertStatus(422);

        $this->postJson('/api/auth/login', ['correo' => 'responsable.ficticio@example.invalid', 'password' => self::CLAVE_PORTAL])->assertOk();
    }

    public function test_el_codigo_vence_y_se_puede_reenviar(): void
    {
        $codigo = $this->invitar($this->menor, $this->responsable);
        Carbon::setTestNow(now()->addHours(73));
        $this->activar('responsable.ficticio@example.invalid', $codigo)->assertStatus(422);

        Mail::fake();
        $acceso = PortalAcceso::first();
        $this->actingAs($this->admision)->postJson("/api/portal-accesos/{$acceso->id}/reenviar")->assertOk();
        $nuevo = null;
        Mail::assertSent(InvitacionPortal::class, function (InvitacionPortal $m) use (&$nuevo) {
            $nuevo = $m->codigo;

            return true;
        });
        $this->activar('responsable.ficticio@example.invalid', (string) $nuevo)->assertOk();
    }

    public function test_reglas_de_invitacion(): void
    {
        // Menor de edad: se invita al responsable, no al paciente.
        $this->actingAs($this->admision)->postJson("/api/pacientes/{$this->menor->id}/portal-accesos", [])->assertStatus(422);
        // Responsable sin correo.
        $this->responsable->update(['correo' => null]);
        $this->actingAs($this->admision)->postJson("/api/pacientes/{$this->menor->id}/portal-accesos", ['responsable_id' => $this->responsable->id])->assertStatus(422);
        // Correo de un usuario interno: no se reutiliza.
        $this->adulto->update(['correo' => $this->coordinador->correo]);
        $this->actingAs($this->admision)->postJson("/api/pacientes/{$this->adulto->id}/portal-accesos", [])->assertStatus(409);
        // Paciente de otra sede: 404.
        $otro = $this->paciente('9800000603', '1990-01-01', 'otro.ficticio@example.invalid', $this->otraSede);
        $this->actingAs($this->admision)->postJson("/api/pacientes/{$otro->id}/portal-accesos", [])->assertNotFound();
        // Solo quien tiene portal.gestionar invita.
        $this->actingAs($this->coordinador)->postJson("/api/pacientes/{$this->menor->id}/portal-accesos", [])->assertForbidden();
    }

    public function test_adulto_ve_sus_citas_sin_motivo_y_no_ve_otros_pacientes(): void
    {
        $codigo = $this->invitar($this->adulto);
        $this->activar('adulto.ficticio@example.invalid', $codigo)->assertOk();
        $u = $this->usuarioPortal('adulto.ficticio@example.invalid');

        $ingreso = Ingreso::create(['paciente_id' => $this->adulto->id, 'fecha_ingreso' => now(), 'servicio_destino' => Episodio::SERVICIO_CONSULTA_EXTERNA]);
        $episodio = Episodio::create([
            'paciente_id' => $this->adulto->id, 'ingreso_id' => $ingreso->id, 'servicio' => Episodio::SERVICIO_CONSULTA_EXTERNA,
            'estado' => Episodio::ESTADO_ACTIVO, 'abierto_at' => now(),
        ]);
        $especialista = $this->usuario('Especialista');
        CitaConsulta::create([
            'paciente_id' => $this->adulto->id, 'episodio_id' => $episodio->id, 'sede_id' => $this->sede->id,
            'especialista_id' => $especialista->id, 'fecha' => '2027-03-15', 'hora_inicio' => '09:00', 'hora_fin' => '09:30',
            'motivo' => 'Motivo clinico ficticio', 'estado' => CitaConsulta::PROGRAMADA, 'created_by' => $this->admision->id,
        ]);

        $this->actingAs($u)->getJson('/api/portal/pacientes')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.relacion', 'Titular')->assertJsonPath('data.0.paciente.documento', '••••••0602');
        $r = $this->actingAs($u)->getJson("/api/portal/pacientes/{$this->adulto->id}/citas")->assertOk()->assertJsonCount(1, 'data');
        $this->assertArrayNotHasKey('motivo', $r->json('data.0'));
        $this->assertStringNotContainsString('Motivo clinico', $r->getContent());

        $this->actingAs($u)->getJson("/api/portal/pacientes/{$this->menor->id}/citas")->assertNotFound();
        // Las rutas internas no le sirven: no tiene permisos ni sedes.
        $this->actingAs($u)->getJson("/api/pacientes/{$this->adulto->id}")->assertForbidden();
        $this->actingAs($u)->getJson('/api/pqrs')->assertForbidden();
        $this->assertTrue(AuditoriaCambio::where('nombre_tabla', 'portal_citas')->where('paciente_id', $this->adulto->id)->exists());
    }

    public function test_solo_ve_los_consentimientos_que_firmo_la_misma_persona(): void
    {
        $codigo = $this->invitar($this->menor, $this->responsable);
        $this->activar('responsable.ficticio@example.invalid', $codigo)->assertOk();
        $u = $this->usuarioPortal('responsable.ficticio@example.invalid');

        $plantilla = ConsentimientoPlantilla::create(['codigo' => 'FICT-01', 'nombre' => 'Consentimiento ficticio', 'activo' => true]);
        $version = ConsentimientoVersion::create(['plantilla_id' => $plantilla->id, 'version' => 1, 'texto' => 'Texto ficticio', 'estado' => 'publicada']);
        $base = [
            'paciente_id' => $this->menor->id, 'version_id' => $version->id, 'texto_hash' => str_repeat('a', 64), 'estado' => ConsentimientoFirmado::FIRMADO,
            'registrado_at' => now(), 'registrado_por' => $this->admision->id, 'registro_hash' => str_repeat('b', 64),
        ];
        ConsentimientoFirmado::create($base + ['firmante_tipo' => 'responsable', 'responsable_id' => $this->responsable->id, 'firmante_nombre' => 'Responsable Ficticio']);
        $otro = Responsable::create([
            'paciente_id' => $this->menor->id, 'nombre' => 'Otro Responsable', 'parentesco' => 'Padre', 'tipo_documento' => 'CC',
            'numero_documento' => '9800000698', 'telefono' => '3000000000', 'es_firmante' => false, 'activo' => true,
        ]);
        ConsentimientoFirmado::create($base + ['firmante_tipo' => 'responsable', 'responsable_id' => $otro->id, 'firmante_nombre' => 'Otro Responsable']);

        $this->actingAs($u)->getJson("/api/portal/pacientes/{$this->menor->id}/consentimientos")->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.documento', 'Consentimiento ficticio');
    }

    public function test_responsable_desactivado_o_acceso_revocado_pierde_el_portal(): void
    {
        $codigo = $this->invitar($this->menor, $this->responsable);
        $this->activar('responsable.ficticio@example.invalid', $codigo)->assertOk();
        $u = $this->usuarioPortal('responsable.ficticio@example.invalid');

        $this->responsable->update(['activo' => false]);
        $this->actingAs($u)->getJson('/api/portal/pacientes')->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($u)->getJson("/api/portal/pacientes/{$this->menor->id}/citas")->assertNotFound();
        $this->responsable->update(['activo' => true]);

        $acceso = PortalAcceso::first();
        $this->actingAs($this->admision)->postJson("/api/portal-accesos/{$acceso->id}/revocar", ['motivo' => 'x'])->assertStatus(422);
        $this->actingAs($this->admision)->postJson("/api/portal-accesos/{$acceso->id}/revocar", ['motivo' => 'Solicitud ficticia de la familia'])
            ->assertOk()->assertJsonPath('data.estado', PortalAcceso::REVOCADO);
        $this->assertFalse((bool) $u->refresh()->esta_activo);
        $this->assertSame(0, $u->tokens()->count());
        // Revocado no cambia; tampoco se borra.
        $this->actingAs($this->admision)->postJson("/api/portal-accesos/{$acceso->id}/revocar", ['motivo' => 'Otra vez ficticio'])->assertStatus(422);
        $this->expectException(ReglaNegocioException::class);
        $acceso->refresh()->delete();
    }

    public function test_se_puede_volver_a_invitar_tras_revocar_y_una_cuenta_activa_suma_pacientes(): void
    {
        $codigo = $this->invitar($this->adulto);
        $this->activar('adulto.ficticio@example.invalid', $codigo)->assertOk();
        $u = $this->usuarioPortal('adulto.ficticio@example.invalid');

        // El mismo correo como responsable de otro paciente: queda activo sin nuevo codigo.
        $r = Responsable::create([
            'paciente_id' => $this->menor->id, 'nombre' => 'Paciente Ficticio adulto', 'parentesco' => 'Hermano', 'tipo_documento' => 'CC',
            'numero_documento' => '9800000602', 'telefono' => '3000000000', 'correo' => 'adulto.ficticio@example.invalid', 'es_firmante' => false, 'activo' => true,
        ]);
        $this->actingAs($this->admision)->postJson("/api/pacientes/{$this->menor->id}/portal-accesos", ['responsable_id' => $r->id])
            ->assertCreated()->assertJsonPath('codigo_enviado', false)->assertJsonPath('data.estado', PortalAcceso::ACTIVO);
        $this->actingAs($this->admision)->postJson("/api/pacientes/{$this->menor->id}/portal-accesos", ['responsable_id' => $r->id])->assertStatus(409);
        $this->actingAs($u)->getJson('/api/portal/pacientes')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_el_rol_portal_no_se_asigna_desde_usuarios(): void
    {
        $super = $this->usuario('Superadmin');
        $this->actingAs($super)->postJson('/api/usuarios', [
            'nombre' => 'Intento ficticio', 'correo' => 'intento.ficticio@example.invalid', 'rol_id' => Rol::where('nombre', 'Portal')->value('id'),
            'password' => self::CLAVE, 'password_confirmation' => self::CLAVE,
        ])->assertStatus(422);
        $this->assertFalse(User::where('correo', 'intento.ficticio@example.invalid')->exists());
    }

    public function test_pqrs_radicada_tramitada_respondida_y_cerrada(): void
    {
        $codigo = $this->invitar($this->menor, $this->responsable);
        $this->activar('responsable.ficticio@example.invalid', $codigo)->assertOk();
        $u = $this->usuarioPortal('responsable.ficticio@example.invalid');

        $r = $this->actingAs($u)->postJson("/api/portal/pacientes/{$this->menor->id}/pqrs", [
            'tipo' => 'peticion', 'asunto' => 'Asunto ficticio', 'descripcion' => 'Descripcion ficticia de la peticion',
        ])->assertCreated()->assertJsonPath('data.radicado', 'PQRS-2027-000001')->assertJsonPath('data.estado', Pqrs::RECIBIDA);
        // 15 dias habiles desde el miercoles 10/03/2027 (sin festivos, A13) = miercoles 31/03/2027.
        $r->assertJsonPath('data.vence_el', '2027-03-31');
        $id = $r->json('data.id');
        $this->actingAs($u)->postJson("/api/portal/pacientes/{$this->adulto->id}/pqrs", [
            'tipo' => 'queja', 'asunto' => 'Asunto ficticio', 'descripcion' => 'Descripcion ficticia de la queja',
        ])->assertNotFound();

        $this->actingAs($this->coordinador)->getJson('/api/pqrs')->assertOk()->assertJsonCount(1, 'data');
        $this->actingAs($this->coordinador)->postJson("/api/pqrs/{$id}/cerrar")->assertStatus(422);
        $this->actingAs($this->coordinador)->postJson("/api/pqrs/{$id}/tramitar", ['nota' => 'Nota interna ficticia'])->assertOk()
            ->assertJsonPath('data.estado', Pqrs::EN_TRAMITE);
        $this->actingAs($this->coordinador)->postJson("/api/pqrs/{$id}/responder", ['respuesta' => 'Respuesta ficticia a la peticion'])->assertOk();
        $this->actingAs($this->coordinador)->postJson("/api/pqrs/{$id}/responder", ['respuesta' => 'Otra respuesta ficticia'])->assertStatus(422);

        $vista = $this->actingAs($u)->getJson("/api/portal/pqrs/{$id}")->assertOk()->assertJsonPath('data.respuesta', 'Respuesta ficticia a la peticion');
        $this->assertArrayNotHasKey('nota_tramite', $vista->json('data'));

        $this->actingAs($this->coordinador)->postJson("/api/pqrs/{$id}/cerrar")->assertOk()->assertJsonPath('data.estado', Pqrs::CERRADA);
        $this->actingAs($this->coordinador)->getJson('/api/dashboard/metrics')->assertOk()->assertJsonPath('data.bloques.pqrs.abiertas', 0);

        // Sin pqrs.gestionar no hay bandeja (el Coordinador base tiene pacientes.todas_sedes: ve todas las sedes, A26).
        $this->actingAs($this->usuario('Facturacion'))->getJson("/api/pqrs/{$id}")->assertForbidden();
        // Otro usuario del portal no la ve.
        $this->actingAs($this->admision)->getJson("/api/portal/pqrs/{$id}")->assertForbidden();
    }

    /** Etapa 6 (matriz de pruebas): la PQRS de un usuario del portal no la ve otro usuario del portal. */
    public function test_otro_usuario_del_portal_no_ve_ni_radica_por_pacientes_ajenos(): void
    {
        $this->activar('responsable.ficticio@example.invalid', $this->invitar($this->menor, $this->responsable))->assertOk();
        $responsable = $this->usuarioPortal('responsable.ficticio@example.invalid');
        $id = $this->actingAs($responsable)->postJson("/api/portal/pacientes/{$this->menor->id}/pqrs", [
            'tipo' => 'peticion', 'asunto' => 'Asunto ficticio', 'descripcion' => 'Descripcion ficticia de la peticion',
        ])->assertCreated()->json('data.id');

        $this->activar('adulto.ficticio@example.invalid', $this->invitar($this->adulto))->assertOk();
        $adulto = $this->usuarioPortal('adulto.ficticio@example.invalid');

        $this->actingAs($adulto)->getJson("/api/portal/pqrs/{$id}")->assertNotFound();
        $this->actingAs($adulto)->getJson("/api/portal/pacientes/{$this->menor->id}/citas")->assertNotFound();
        $this->actingAs($adulto)->postJson("/api/portal/pacientes/{$this->menor->id}/pqrs", [
            'tipo' => 'queja', 'asunto' => 'Asunto ficticio', 'descripcion' => 'Descripcion ficticia de la queja',
        ])->assertNotFound();
        $this->assertSame(1, Pqrs::count());
    }

    /** Etapa 6 (matriz de pruebas): la activacion publica limita los intentos (throttle 5 por minuto). */
    public function test_la_activacion_limita_los_intentos(): void
    {
        $this->invitar($this->menor, $this->responsable);
        for ($i = 0; $i < 5; $i++) {
            $this->activar('responsable.ficticio@example.invalid', 'MALCODIG')->assertStatus(422);
        }
        $this->activar('responsable.ficticio@example.invalid', 'MALCODIG')->assertStatus(429);
    }

    public function test_dias_habiles_saltan_fines_de_semana(): void
    {
        $viernes = CarbonImmutable::parse('2027-03-12');
        $this->assertSame('2027-03-15', PqrsService::sumarDiasHabiles($viernes, 1)->toDateString());
        $this->assertSame('2027-03-19', PqrsService::sumarDiasHabiles($viernes, 5)->toDateString());
    }
}
