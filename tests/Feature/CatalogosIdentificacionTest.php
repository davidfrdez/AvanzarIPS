<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditoriaCambio;
use App\Models\Cie10;
use App\Models\Rol;
use App\Models\TipoDocumento;
use App\Models\User;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Database\Seeders\TiposDocumentoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogosIdentificacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class, TiposDocumentoSeeder::class]);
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

    /** Crea un CSV temporal con datos FICTICIOS (no son codigos reales del catalogo oficial). */
    private function csv(string $contenido): string
    {
        $ruta = tempnam(sys_get_temp_dir(), 'cie');
        file_put_contents($ruta, $contenido);

        return $ruta;
    }

    public function test_tipos_de_documento_sembrados_con_un_provisional(): void
    {
        $this->seed(TiposDocumentoSeeder::class); // idempotente

        $this->assertSame(7, TipoDocumento::count());
        $this->assertSame(['PROV'], TipoDocumento::where('es_provisional', true)->pluck('codigo')->all());

        $r = $this->actingAs($this->usuario('Admision'), 'sanctum')->getJson('/api/tipos-documento')->assertOk();
        $this->assertContains('CC', array_column($r->json('data'), 'codigo'));
        $this->assertArrayHasKey('es_provisional', $r->json('data.0'));
    }

    public function test_solo_quien_gestiona_catalogos_crea_tipos_y_el_codigo_no_cambia(): void
    {
        $this->actingAs($this->usuario('Admision'), 'sanctum')
            ->postJson('/api/tipos-documento', ['codigo' => 'XX', 'nombre' => 'Tipo ficticio'])->assertForbidden();

        $admin = $this->usuario('Superadmin');
        $id = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/tipos-documento', ['codigo' => 'XX', 'nombre' => 'Tipo ficticio'])->assertCreated()->json('data.id');

        $this->putJson("/api/tipos-documento/{$id}", ['codigo' => 'YY'])->assertStatus(422);
        $this->putJson("/api/tipos-documento/{$id}", ['activo' => false])->assertOk();

        $this->assertTrue(AuditoriaCambio::where('nombre_tabla', 'tipos_documento')->where('registro_id', $id)->where('accion', 'EDITAR')->exists());
        $this->postJson('/api/sedes', ['nombre' => 'Sede ficticia', 'es_provisional' => true])->assertStatus(422);
    }

    public function test_importa_cie10_valida_y_es_idempotente(): void
    {
        $archivo = $this->csv("codigo;descripcion;sexo_aplica;edad_minima;edad_maxima\nZ991;Diagnostico ficticio uno;;;\nZ992;Diagnostico ficticio dos;F;10;50\n");

        $this->artisan('catalogos:importar-cie10', ['archivo' => $archivo])->assertSuccessful();
        $this->assertSame(2, Cie10::count());

        // Reimportar actualiza en vez de duplicar.
        file_put_contents($archivo, "codigo;descripcion\nZ991;Descripcion ficticia corregida\n");
        $this->artisan('catalogos:importar-cie10', ['archivo' => $archivo])->assertSuccessful();
        $this->assertSame(2, Cie10::count());
        $this->assertSame('Descripcion ficticia corregida', Cie10::where('codigo', 'Z991')->value('descripcion'));

        $this->assertSame(2, AuditoriaCambio::where('nombre_tabla', 'cie10')->where('accion', 'CARGA_MASIVA')->count());
    }

    public function test_importacion_con_errores_no_guarda_nada(): void
    {
        $archivo = $this->csv("codigo;descripcion;sexo_aplica\nZ991;Ficticio;\n123;Codigo malo;\nZ993;Ficticio;X\nZ991;Repetido;\n");

        $this->artisan('catalogos:importar-cie10', ['archivo' => $archivo])->assertFailed();
        $this->assertSame(0, Cie10::count());

        $this->artisan('catalogos:importar-cie10', ['archivo' => $this->csv("descripcion\nSin codigo\n")])->assertFailed();
    }

    public function test_busqueda_cie10_por_codigo_texto_y_restricciones(): void
    {
        Cie10::insert([
            ['codigo' => 'Z991', 'descripcion' => 'Ficticio general', 'sexo_aplica' => null, 'edad_minima' => null, 'edad_maxima' => null, 'activo' => true],
            ['codigo' => 'Z992', 'descripcion' => 'Ficticio solo femenino adulto', 'sexo_aplica' => 'F', 'edad_minima' => 18, 'edad_maxima' => null, 'activo' => true],
            ['codigo' => 'Z993', 'descripcion' => 'Ficticio inactivo', 'sexo_aplica' => null, 'edad_minima' => null, 'edad_maxima' => null, 'activo' => false],
        ]);

        $this->actingAs($this->usuario('Medico'), 'sanctum');

        $codigos = fn (string $q) => array_column($this->getJson("/api/cie10?{$q}")->assertOk()->json('data'), 'codigo');

        $this->assertSame(['Z991', 'Z992'], $codigos('buscar=z99'));
        $this->assertSame(['Z992'], $codigos('buscar=femenino'));
        $this->assertSame(['Z991'], $codigos('buscar=Z99&sexo=M'));
        $this->assertSame(['Z991'], $codigos('buscar=Z99&sexo=F&edad=5'));
        $this->getJson('/api/cie10?sexo=X')->assertStatus(422);
    }

    public function test_aplica_a_respeta_restricciones(): void
    {
        $d = new Cie10(['sexo_aplica' => 'F', 'edad_minima' => 18, 'edad_maxima' => 60]);

        $this->assertTrue($d->aplicaA('F', 30));
        $this->assertFalse($d->aplicaA('M', 30));
        $this->assertFalse($d->aplicaA('F', 10));
        $this->assertFalse($d->aplicaA('F', 70));
        $this->assertTrue($d->aplicaA(null, null));
    }
}
