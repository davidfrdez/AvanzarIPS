<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\ReglaNegocioException;
use App\Models\AreaIntervencion;
use App\Models\AuditoriaCambio;
use App\Models\CanalAprendizaje;
use App\Models\ModalidadHoras;
use App\Models\NivelFuncionalidad;
use App\Models\ObjetivoRehabilitacion;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Database\Seeders\CatalogosRehabilitacionSeeder;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class CatalogosRehabilitacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, CatalogosRehabilitacionSeeder::class]);
    }

    private function usuario(string $rol): User
    {
        $u = (new User())->forceFill([
            'nombre' => "Ficticio {$rol}", 'correo' => strtolower($rol).'.'.uniqid().'@example.invalid',
            'password' => 'ClaveSegura123', 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();

        return $u;
    }

    /**
     * Libro FICTICIO con la estructura de F2 (no contiene objetivos reales).
     *
     * @param  array<string, list<array{0: string, 1?: string, 2?: string}>>  $areas  hoja => filas [codigo, texto, marca]
     */
    private function libro(array $areas = [], bool $conCaptura = true): string
    {
        $libro = new Spreadsheet();
        $libro->removeSheetByIndex(0);

        $hoja = function (string $nombre, array $filas) use ($libro): void {
            $h = $libro->createSheet();
            $h->setTitle($nombre);
            foreach ($filas as $i => $fila) {
                foreach ($fila as $col => $valor) {
                    $h->setCellValueExplicit($col.($i + 1), $valor, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
        };

        if ($conCaptura) {
            // Hoja de captura con un "paciente" ficticio: el comando no debe leerla.
            $hoja('DILIGENCIAR', [['A' => 'NO-LEER-PACIENTE', 'C' => 'Texto de captura que no es catalogo']]);
        }
        $hoja('CANAL', [
            ['B' => 'Simbolo'],
            ['A' => 'CANAL FICTICIO UNO', 'C' => 'Descripcion ficticia del canal uno'],
            ['A' => 'CANAL FICTICIO DOS', 'C' => 'Descripcion ficticia del canal dos'],
            ['B' => '†'],
        ]);
        $hoja('FUNCIONALIDAD', [['A' => 'ALTA', 'C' => 'ALTA'], ['A' => 'MEDIA', 'C' => 'MEDIA'], ['A' => 'BAJA', 'C' => 'BAJA']]);

        $porDefecto = [['1.1', '  Objetivo ficticio uno  '], ['1.2.1', 'Objetivo ficticio dos', '*'], ['.', '.']];
        foreach (array_keys(CatalogosRehabilitacionSeeder::AREAS) as $area) {
            $filas = [['A' => 'CODIGO', 'C' => 'OBJETIVO TTO']];
            foreach ($areas[$area] ?? $porDefecto as $f) {
                $filas[] = array_filter(['A' => $f[0], 'C' => $f[1] ?? '', 'B' => $f[2] ?? ''], fn ($v) => $v !== '');
            }
            $hoja($area, $filas);
        }

        $ruta = tempnam(sys_get_temp_dir(), 'f2').'.xlsx';
        (new Xlsx($libro))->save($ruta);

        return $ruta;
    }

    public function test_seeder_siembra_areas_funcionalidad_y_modalidades_de_forma_idempotente(): void
    {
        $this->seed(CatalogosRehabilitacionSeeder::class);

        $this->assertSame(5, AreaIntervencion::count());
        $this->assertSame(['ALTA', 'MEDIA', 'BAJA'], NivelFuncionalidad::orderBy('orden')->pluck('nombre')->all());
        $this->assertSame([20, 40, 60], ModalidadHoras::orderBy('horas_mes')->pluck('horas_mes')->all());
    }

    public function test_importa_solo_las_hojas_de_catalogo_y_es_idempotente(): void
    {
        $archivo = $this->libro();

        $this->artisan('catalogos:importar-objetivos', ['archivo' => $archivo])->assertSuccessful();

        $this->assertSame(10, ObjetivoRehabilitacion::count()); // 2 por area; la fila "." se ignora
        $cognitivo = AreaIntervencion::where('codigo', 'COGNITIVO')->value('id');
        $uno = ObjetivoRehabilitacion::where('area_id', $cognitivo)->where('codigo', '1.1')->first();
        $this->assertSame('Objetivo ficticio uno', $uno->descripcion); // sin espacios extremos
        $this->assertSame('*', ObjetivoRehabilitacion::where('area_id', $cognitivo)->where('codigo', '1.2.1')->value('marca'));
        $this->assertSame(['CANAL FICTICIO UNO', 'CANAL FICTICIO DOS'], CanalAprendizaje::orderBy('orden')->pluck('nombre')->all());
        $this->assertSame(3, NivelFuncionalidad::count());
        $this->assertFalse(ObjetivoRehabilitacion::where('descripcion', 'like', '%captura%')->exists());

        // Reimportar actualiza sin duplicar y no reactiva lo desactivado.
        $uno->update(['activo' => false]);
        $this->artisan('catalogos:importar-objetivos', ['archivo' => $this->libro(['COGNITIVO' => [['1.1', 'Objetivo ficticio corregido']]])])->assertSuccessful();
        $this->assertSame(10, ObjetivoRehabilitacion::count());
        $this->assertSame('Objetivo ficticio corregido', $uno->refresh()->descripcion);
        $this->assertFalse($uno->activo);

        $this->assertSame(2, AuditoriaCambio::where('nombre_tabla', 'objetivos_rehabilitacion')->where('accion', 'CARGA_MASIVA')->count());
    }

    public function test_codigos_repetidos_detienen_la_carga_salvo_omitirlos_explicitamente(): void
    {
        $archivo = $this->libro(['CONDUCTUAL' => [['2.1.1', 'Ficticio A'], ['2.1.1', 'Ficticio B'], ['2.1.2', 'Ficticio C']]]);

        $this->artisan('catalogos:importar-objetivos', ['archivo' => $archivo])->assertFailed();
        $this->assertSame(0, ObjetivoRehabilitacion::count());

        $this->artisan('catalogos:importar-objetivos', ['archivo' => $archivo, '--simular' => true, '--omitir-repetidos' => true])->assertSuccessful();
        $this->assertSame(0, ObjetivoRehabilitacion::count());

        $this->artisan('catalogos:importar-objetivos', ['archivo' => $archivo, '--omitir-repetidos' => true])
            ->expectsOutputToContain('codigo 2.1.1 repetido')->assertSuccessful();
        $conductual = AreaIntervencion::where('codigo', 'CONDUCTUAL')->value('id');
        $this->assertSame('Ficticio A', ObjetivoRehabilitacion::where('area_id', $conductual)->where('codigo', '2.1.1')->value('descripcion'));
    }

    public function test_rechaza_codigos_invalidos_hojas_faltantes_y_archivos_que_no_son_excel(): void
    {
        $this->artisan('catalogos:importar-objetivos', ['archivo' => $this->libro(['FISIOTERAPIA' => [['1.a', 'Ficticio'], ['1.2', '']]])])
            ->assertFailed();
        $this->assertSame(0, ObjetivoRehabilitacion::count());

        AreaIntervencion::create(['codigo' => 'AREA_NUEVA', 'nombre' => 'Area ficticia', 'orden' => 99]);
        $this->artisan('catalogos:importar-objetivos', ['archivo' => $this->libro()])
            ->expectsOutputToContain('Faltan hojas de catalogo: AREA_NUEVA')->assertFailed();

        $texto = tempnam(sys_get_temp_dir(), 'f2');
        file_put_contents($texto, 'no es un excel');
        $this->artisan('catalogos:importar-objetivos', ['archivo' => $texto])->assertFailed();
    }

    public function test_gestion_de_objetivos_por_api_respeta_permisos_y_clave_unica(): void
    {
        $cognitivo = AreaIntervencion::where('codigo', 'COGNITIVO')->value('id');
        $fisio = AreaIntervencion::where('codigo', 'FISIOTERAPIA')->value('id');
        $nuevo = ['area_id' => $cognitivo, 'codigo' => '9.1', 'descripcion' => 'Objetivo ficticio de prueba'];

        $this->actingAs($this->usuario('Medico'), 'sanctum')->postJson('/api/objetivos-rehabilitacion', $nuevo)->assertForbidden();
        $this->actingAs($this->usuario('Admision'), 'sanctum')->getJson('/api/objetivos-rehabilitacion')->assertForbidden();

        $this->actingAs($this->usuario('Coordinador'), 'sanctum');
        $id = $this->postJson('/api/objetivos-rehabilitacion', $nuevo)->assertCreated()->json('data.id');
        $this->postJson('/api/objetivos-rehabilitacion', $nuevo)->assertStatus(422);
        $this->postJson('/api/objetivos-rehabilitacion', ['codigo' => '9.x'] + $nuevo)->assertStatus(422);
        $otroId = $this->postJson('/api/objetivos-rehabilitacion', ['area_id' => $fisio] + $nuevo)->assertCreated()->json('data.id');

        // Reasignar al area donde ya existe el codigo: conflicto. Cambiar el codigo y reasignar: valido.
        $this->putJson("/api/objetivos-rehabilitacion/{$otroId}", ['area_id' => $cognitivo])->assertStatus(422);
        $this->putJson("/api/objetivos-rehabilitacion/{$otroId}", ['area_id' => $cognitivo, 'codigo' => '9.2', 'orden' => 5])->assertOk();

        $this->putJson("/api/objetivos-rehabilitacion/{$id}", ['activo' => false])->assertOk();
        $this->actingAs($this->usuario('Medico'), 'sanctum');
        $codigos = array_column($this->getJson("/api/objetivos-rehabilitacion?area_id={$cognitivo}")->assertOk()->json('data'), 'codigo');
        $this->assertSame(['9.2'], $codigos);
        $this->assertCount(2, $this->getJson('/api/objetivos-rehabilitacion?todos=1&buscar=ficticio')->json('data'));

        $this->assertTrue(AuditoriaCambio::where('nombre_tabla', 'objetivos_rehabilitacion')->where('registro_id', $id)->where('accion', 'EDITAR')->exists());

        $this->expectException(ReglaNegocioException::class);
        ObjetivoRehabilitacion::findOrFail($id)->delete();
    }

    public function test_catalogos_auxiliares_lectura_abierta_y_escritura_con_permiso(): void
    {
        $sedeA = Sede::create(['nombre' => 'Sede ficticia A', 'activo' => true]);
        $sedeB = Sede::create(['nombre' => 'Sede ficticia B', 'activo' => true]);

        $this->actingAs($this->usuario('Admision'), 'sanctum');
        $this->assertCount(5, $this->getJson('/api/areas-intervencion')->assertOk()->json('data'));
        $this->postJson('/api/consultorios', ['sede_id' => $sedeA->id, 'nombre' => 'Consultorio 1'])->assertForbidden();
        $this->postJson('/api/canales-aprendizaje', ['nombre' => 'Canal ficticio'])->assertForbidden();

        $this->actingAs($this->usuario('Administrador'), 'sanctum');
        $c1 = $this->postJson('/api/consultorios', ['sede_id' => $sedeA->id, 'nombre' => 'Consultorio 1', 'capacidad_maxima' => 6])->assertCreated()->json('data.id');
        $this->postJson('/api/consultorios', ['sede_id' => $sedeA->id, 'nombre' => 'Consultorio 1'])->assertStatus(422);
        $this->postJson('/api/consultorios', ['sede_id' => $sedeB->id, 'nombre' => 'Consultorio 1'])->assertCreated();
        $this->putJson("/api/consultorios/{$c1}", ['capacidad_maxima' => 30])->assertStatus(422);
        $this->putJson("/api/consultorios/{$c1}", ['sede_id' => $sedeB->id])->assertStatus(422);
        $this->assertCount(1, $this->getJson("/api/consultorios?sede_id={$sedeB->id}")->json('data'));

        $this->postJson('/api/modalidades-horas', ['horas_mes' => 32, 'nombre' => '32 horas/mes'])->assertCreated();
        $this->postJson('/api/modalidades-horas', ['horas_mes' => 20, 'nombre' => 'Repetida'])->assertStatus(422);
        $id20 = ModalidadHoras::where('horas_mes', 20)->value('id');
        $this->putJson("/api/modalidades-horas/{$id20}", ['horas_mes' => 21])->assertStatus(422);
        $this->putJson("/api/modalidades-horas/{$id20}", ['activo' => false])->assertOk();
        $this->assertSame([32, 40, 60], array_column($this->getJson('/api/modalidades-horas')->json('data'), 'horas_mes'));

        $area = $this->postJson('/api/areas-intervencion', ['codigo' => 'NEUROPSICOLOGIA', 'nombre' => 'Neuropsicología'])->assertCreated()->json('data.id');
        $this->putJson("/api/areas-intervencion/{$area}", ['codigo' => 'OTRA'])->assertStatus(422);
        $this->postJson('/api/areas-intervencion', ['codigo' => 'minusculas', 'nombre' => 'Otra'])->assertStatus(422);
    }
}
