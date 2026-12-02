<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditoriaCambio;
use App\Models\Paciente;
use App\Models\Rol;
use App\Models\User;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class]);
    }

    private function usuario(string $rol, ?string $correo = null): User
    {
        $u = (new User())->forceFill([
            'nombre' => "Ficticio {$rol}", 'correo' => $correo ?? strtolower($rol).'@example.invalid',
            'password' => self::CLAVE, 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();

        return $u;
    }

    public function test_la_auditoria_de_usuarios_no_guarda_hash_ni_datos_personales(): void
    {
        $this->usuario('Medico', 'secreto.pii@example.invalid');

        $texto = AuditoriaCambio::where('nombre_tabla', 'usuarios')->pluck('detalles')->implode(' ');

        $this->assertStringNotContainsString('$2y$', $texto);
        $this->assertStringNotContainsString('secreto.pii', $texto);
        $this->assertStringNotContainsString('Ficticio', $texto);
        $this->assertStringContainsString('"campos"', $texto);
    }

    public function test_cambio_de_clave_registra_el_campo_pero_no_su_valor(): void
    {
        $u = $this->usuario('Medico');
        $u->password = 'OtraClaveSegura456';
        $u->save();

        $ultimo = AuditoriaCambio::where('nombre_tabla', 'usuarios')->where('accion', 'EDITAR')->latest('id')->first();
        $this->assertStringContainsString('password', $ultimo->detalles);
        $this->assertStringNotContainsString('$2y$', $ultimo->detalles);
        $this->assertStringNotContainsString('OtraClave', $ultimo->detalles);
    }

    public function test_auditoria_de_paciente_no_copia_nombre_ni_documento(): void
    {
        $this->actingAs($this->usuario('Admision'), 'sanctum');
        $p = Paciente::create([
            'tipo_documento' => 'CC', 'cedula' => '9999999999', 'nombres' => 'Nombre', 'apellidos' => 'Apellido',
            'fecha_nacimiento' => '2015-01-01', 'sexo' => 'M', 'direccion' => 'Calle Ficticia 1',
            'barrio' => 'Barrio Ficticio', 'telefono' => '3000000000', 'eps' => 'EPS Ficticia',
        ]);

        $fila = AuditoriaCambio::where('nombre_tabla', 'pacientes')->where('registro_id', $p->id)->first();
        $this->assertSame($p->id, $fila->paciente_id);
        $this->assertStringNotContainsString('9999999999', $fila->detalles);
        $this->assertStringNotContainsString('Apellido', $fila->detalles);
    }

    public function test_login_exitoso_fallido_y_logout_quedan_registrados(): void
    {
        $u = $this->usuario('Medico');

        $this->postJson('/api/auth/login', ['correo' => $u->correo, 'password' => 'mala'])->assertStatus(422);
        $token = $this->postJson('/api/auth/login', ['correo' => $u->correo, 'password' => self::CLAVE])->json('data.token');
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();

        $acciones = AuditoriaCambio::where('nombre_tabla', 'usuarios')->where('registro_id', $u->id)->pluck('accion')->all();
        $this->assertContains('INICIO_SESION_FALLIDO', $acciones);
        $this->assertContains('INICIO_SESION', $acciones);
        $this->assertContains('CIERRE_SESION', $acciones);
    }

    public function test_la_lectura_de_datos_clinicos_queda_auditada_sin_valores_de_filtros(): void
    {
        $medico = $this->usuario('Medico');
        $this->actingAs($medico, 'sanctum');

        $this->getJson('/api/historias-ingreso?paciente_id=7&buscar=Nombre+Apellido')->assertOk();

        $fila = AuditoriaCambio::where('accion', 'CONSULTAR')->where('nombre_tabla', 'historias-ingreso')->first();
        $this->assertNotNull($fila);
        $this->assertSame($medico->id, $fila->usuario_id);
        $this->assertSame(7, $fila->paciente_id);
        $this->assertStringNotContainsString('Apellido', $fila->detalles);
        $this->assertStringContainsString('buscar', $fila->detalles); // nombre del filtro, no su valor
    }

    public function test_una_lectura_denegada_no_registra_consulta(): void
    {
        $this->actingAs($this->usuario('Admision'), 'sanctum');
        $this->getJson('/api/historias-ingreso')->assertForbidden();

        $this->assertSame(0, AuditoriaCambio::where('accion', 'CONSULTAR')->count());
    }

    public function test_consultar_la_auditoria_tambien_queda_registrado(): void
    {
        $this->actingAs($this->usuario('Auditor'), 'sanctum');
        $this->getJson('/api/auditoria')->assertOk();

        $this->assertSame(1, AuditoriaCambio::where('accion', 'CONSULTAR')->where('nombre_tabla', 'auditoria_cambios')->count());
    }

    public function test_listado_de_auditoria_paginado_con_filtros(): void
    {
        $auditor = $this->usuario('Auditor');
        $this->actingAs($auditor, 'sanctum');
        $this->usuario('Medico'); // su alta queda auditada con el auditor como actor

        $r = $this->getJson("/api/auditoria?usuario_id={$auditor->id}&por_pagina=1")->assertOk();
        $this->assertCount(1, $r->json('data'));
        $this->assertGreaterThanOrEqual(1, $r->json('total'));

        $this->getJson('/api/auditoria?accion=NO_EXISTE')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/auditoria?hasta=2000-01-01&desde=2030-01-01')->assertStatus(422);
    }

    public function test_los_registros_de_auditoria_son_inmodificables_en_eloquent(): void
    {
        $this->usuario('Medico');
        $fila = AuditoriaCambio::first();

        $this->expectException(\RuntimeException::class);
        $fila->update(['accion' => 'X']);
    }

    public function test_el_comando_de_proteccion_bloquea_update_y_delete_en_la_base(): void
    {
        $this->usuario('Medico');
        $this->artisan('auditoria:proteger')->assertSuccessful();

        try {
            DB::table('auditoria_cambios')->update(['accion' => 'HACK']);
            $this->fail('El UPDATE directo debio ser bloqueado');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('inmodificable', $e->getMessage());
        }

        try {
            DB::table('auditoria_cambios')->delete();
            $this->fail('El DELETE directo debio ser bloqueado');
        } catch (\Throwable $e) {
            $this->assertStringContainsString('inmodificable', $e->getMessage());
        }

        $this->artisan('auditoria:proteger --quitar')->assertSuccessful();
        $this->assertGreaterThan(0, DB::table('auditoria_cambios')->update(['accion' => 'OK']));
    }
}
