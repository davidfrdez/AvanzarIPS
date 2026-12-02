<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditoriaCambio;
use App\Models\Eps;
use App\Models\OrdenMedica;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TiposDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Registro de pacientes (4a.2): identificador tipo + numero, provisional, responsables y alcance por sede. Datos ficticios. */
class PacientesTest extends TestCase
{
    use RefreshDatabase;

    private Sede $norte;

    private Sede $sur;

    private Eps $eps;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, TiposDocumentoSeeder::class]);
        $this->norte = Sede::create(['nombre' => 'Sede Norte ficticia', 'codigo' => 'SN', 'activo' => true]);
        $this->sur = Sede::create(['nombre' => 'Sede Sur ficticia', 'codigo' => 'SS', 'activo' => true]);
        $this->eps = Eps::create(['nombre' => 'EPS Ficticia', 'codigo' => 'EF', 'activo' => true]);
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

    /** @return array<string, mixed> */
    private function datos(array $extra = []): array
    {
        return $extra + [
            'tipo_documento' => 'CC', 'cedula' => '9000000001', 'nombres' => 'Paciente', 'apellidos' => 'De Prueba',
            'fecha_nacimiento' => '1980-05-10', 'sexo' => 'F', 'direccion' => 'Calle ficticia 1', 'barrio' => 'Barrio ficticio',
            'telefono' => '3000000000', 'sede_id' => $this->norte->id, 'eps_id' => $this->eps->id,
        ];
    }

    private function paciente(Sede $sede, string $cedula, string $nombres = 'Ana', string $apellidos = 'Ficticia'): Paciente
    {
        return Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => $cedula, 'nombres' => $nombres, 'apellidos' => $apellidos,
            'fecha_nacimiento' => '1990-01-01', 'sexo' => 'F', 'direccion' => 'Dir', 'barrio' => 'Bar',
            'telefono' => '3000000000', 'eps' => 'EPS Ficticia', 'sede_id' => $sede->id,
        ]);
    }

    public function test_crea_paciente_con_responsables_y_copia_nombre_de_eps(): void
    {
        $admision = $this->usuario('Admision', [$this->norte]);

        $r = $this->actingAs($admision, 'sanctum')->postJson('/api/pacientes', $this->datos([
            'responsables' => [
                ['nombre' => 'Responsable Uno', 'parentesco' => 'Hija', 'es_firmante' => true],
                ['nombre' => 'Responsable Dos', 'parentesco' => 'Hijo'],
            ],
        ]))->assertCreated();

        $r->assertJsonPath('data.sede_id', $this->norte->id)
            ->assertJsonPath('data.documento_provisional', false)
            ->assertJsonCount(2, 'data.responsables');
        $this->assertSame('EPS Ficticia', Paciente::first()->eps);
        $this->assertSame($admision->id, Paciente::first()->created_by);
    }

    public function test_tipo_y_numero_duplicado_da_409_pero_otro_tipo_se_permite(): void
    {
        $admision = $this->usuario('Admision', [$this->norte]);
        $this->actingAs($admision, 'sanctum')->postJson('/api/pacientes', $this->datos())->assertCreated();

        $this->postJson('/api/pacientes', $this->datos())->assertStatus(409)->assertJsonPath('code', 'regla_negocio');
        $this->postJson('/api/pacientes', $this->datos(['tipo_documento' => 'TI']))->assertCreated();

        Paciente::where('tipo_documento', 'CC')->first()->delete();
        $this->postJson('/api/pacientes', $this->datos())->assertStatus(409)->assertJsonFragment(['message' => 'Ya existe un paciente con este documento, dado de baja. Debe restaurarse en lugar de crear uno nuevo.']);
    }

    public function test_documento_provisional_se_genera_y_luego_se_reemplaza_por_el_real(): void
    {
        $admision = $this->usuario('Admision', [$this->norte]);
        $datos = $this->datos(['tipo_documento' => 'PROV']);
        unset($datos['cedula']);

        $r = $this->actingAs($admision, 'sanctum')->postJson('/api/pacientes', $datos)->assertCreated();
        $id = $r->json('data.id');
        $this->assertTrue($r->json('data.documento_provisional'));
        $this->assertStringStartsWith('P', $r->json('data.cedula'));

        // Sin numero al pasar a un tipo real: error.
        $this->putJson("/api/pacientes/{$id}", ['tipo_documento' => 'CC'])->assertUnprocessable()->assertJsonValidationErrors('cedula');

        $this->putJson("/api/pacientes/{$id}", ['tipo_documento' => 'CC', 'cedula' => '9000000099'])->assertOk()
            ->assertJsonPath('data.documento_provisional', false)
            ->assertJsonPath('data.cedula', '9000000099');
    }

    public function test_numero_obligatorio_si_el_tipo_no_es_provisional(): void
    {
        $datos = $this->datos();
        unset($datos['cedula']);
        $this->actingAs($this->usuario('Admision', [$this->norte]), 'sanctum')
            ->postJson('/api/pacientes', $datos)->assertUnprocessable()->assertJsonValidationErrors('cedula');
    }

    public function test_alcance_por_sede_en_listado_detalle_y_formularios(): void
    {
        $pNorte = $this->paciente($this->norte, '9100000001');
        $pSur = $this->paciente($this->sur, '9100000002');
        $medico = $this->usuario('Medico', [$this->norte]);
        OrdenMedica::create(['paciente_id' => $pNorte->id, 'medico_id' => $medico->id, 'descripcion' => 'Orden ficticia', 'fecha_orden' => '2026-01-01']);
        OrdenMedica::create(['paciente_id' => $pSur->id, 'medico_id' => $medico->id, 'descripcion' => 'Orden ficticia', 'fecha_orden' => '2026-01-01']);

        $this->actingAs($medico, 'sanctum');
        $ids = collect($this->getJson('/api/pacientes')->assertOk()->json('data'))->pluck('id')->all();
        $this->assertSame([$pNorte->id], $ids);

        $this->getJson("/api/pacientes/{$pNorte->id}")->assertOk();
        $this->getJson("/api/pacientes/{$pSur->id}")->assertNotFound();

        $ordenes = collect($this->getJson('/api/ordenes-medicas')->assertOk()->json('data'))->pluck('paciente_id')->all();
        $this->assertSame([$pNorte->id], $ordenes);

        $this->postJson('/api/ordenes-medicas', ['paciente_id' => $pSur->id, 'descripcion' => 'x', 'fecha_orden' => '2026-01-02'])->assertNotFound();

        // PDF de historia: alguien con historial.ver pero solo con la sede Norte.
        $coord = $this->usuario('Coordinador', [$this->norte]);
        $coord->rol->permisos()->detach(\App\Models\Permiso::where('vista', 'pacientes.todas_sedes')->value('id'));
        $this->actingAs($coord->fresh(), 'sanctum')->getJson("/api/pacientes/{$pSur->id}/exportar-historia")->assertNotFound();
    }

    public function test_sin_sedes_no_ve_pacientes_y_no_puede_registrar_en_sede_ajena(): void
    {
        $this->paciente($this->norte, '9200000001');
        $sinSede = $this->usuario('Admision');

        $this->actingAs($sinSede, 'sanctum')->getJson('/api/pacientes')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson('/api/pacientes', $this->datos())->assertUnprocessable()->assertJsonValidationErrors('sede_id');
    }

    public function test_todas_las_sedes_ve_todo_incluidos_pacientes_sin_sede(): void
    {
        $this->paciente($this->norte, '9300000001');
        $this->paciente($this->sur, '9300000002');
        Paciente::create($this->datos(['cedula' => '9300000003', 'sede_id' => null, 'eps' => 'EPS Ficticia']));

        $this->actingAs($this->usuario('Coordinador'), 'sanctum')
            ->getJson('/api/pacientes')->assertOk()->assertJsonCount(3, 'data');
    }

    public function test_responsables_maximo_dos_activos_y_un_solo_firmante(): void
    {
        $p = $this->paciente($this->norte, '9400000001');
        $this->actingAs($this->usuario('Admision', [$this->norte]), 'sanctum');

        $uno = $this->postJson("/api/pacientes/{$p->id}/responsables", ['nombre' => 'Uno', 'parentesco' => 'Hija', 'es_firmante' => true])->assertCreated()->json('data.id');
        $dos = $this->postJson("/api/pacientes/{$p->id}/responsables", ['nombre' => 'Dos', 'parentesco' => 'Hijo', 'es_firmante' => true])->assertCreated()->json('data.id');
        $this->postJson("/api/pacientes/{$p->id}/responsables", ['nombre' => 'Tres', 'parentesco' => 'Nieto'])->assertUnprocessable()->assertJsonPath('code', 'regla_negocio');

        // El segundo firmante reemplaza al primero.
        $this->assertSame([$dos], $p->responsables()->where('es_firmante', true)->pluck('id')->all());

        // Al desactivar, deja de ser firmante y libera el cupo.
        $this->putJson("/api/pacientes/{$p->id}/responsables/{$dos}", ['activo' => false])->assertOk()->assertJsonPath('data.es_firmante', false);
        $this->postJson("/api/pacientes/{$p->id}/responsables", ['nombre' => 'Tres', 'parentesco' => 'Nieto'])->assertCreated();

        // Reactivar con el cupo lleno no se permite.
        $this->putJson("/api/pacientes/{$p->id}/responsables/{$dos}", ['activo' => true])->assertUnprocessable();

        // Un responsable de otro paciente no se edita por esta ruta.
        $otro = $this->paciente($this->norte, '9400000002');
        $this->putJson("/api/pacientes/{$otro->id}/responsables/{$uno}", ['nombre' => 'X'])->assertNotFound();
    }

    public function test_busqueda_por_documento_y_por_nombre(): void
    {
        $this->paciente($this->norte, '9500000001', 'Maria Jose', 'Rojas Ficticia');
        $this->paciente($this->norte, '9500000002', 'Pedro', 'Gomez Ficticio');
        $this->actingAs($this->usuario('Admision', [$this->norte]), 'sanctum');

        $this->getJson('/api/pacientes?buscar=95000000')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/pacientes?buscar=maria rojas')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.cedula', '9500000001');
        $this->getJson('/api/pacientes?buscar=inexistente')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_editar_requiere_permiso_y_auditoria_no_guarda_datos_personales(): void
    {
        $p = $this->paciente($this->norte, '9600000001');

        $this->actingAs($this->usuario('Medico', [$this->norte]), 'sanctum')
            ->putJson("/api/pacientes/{$p->id}", ['telefono' => '3110000000'])->assertForbidden();

        $this->actingAs($this->usuario('Admision', [$this->norte]), 'sanctum')
            ->putJson("/api/pacientes/{$p->id}", ['telefono' => '3110000000', 'sede_id' => $this->norte->id])->assertOk();

        $detalles = AuditoriaCambio::where('nombre_tabla', 'pacientes')->pluck('detalles')->implode(' ');
        $this->assertStringNotContainsString('3110000000', $detalles);
        $this->assertStringNotContainsString('9600000001', $detalles);
        $this->assertStringContainsString('telefono', $detalles);
    }
}
