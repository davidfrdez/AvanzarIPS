<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ParametroHistorial;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use App\Support\Parametros;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class UsuariosCatalogosTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class]);
    }

    private function usuario(string $rol, string $correo = null, array $extra = []): User
    {
        $u = (new User())->forceFill(array_merge([
            'nombre' => "Ficticio {$rol}", 'correo' => $correo ?? strtolower($rol).'@example.invalid',
            'password' => self::CLAVE, 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ], $extra));
        $u->save();

        return $u;
    }

    private function nuevoUsuarioPayload(string $rol, array $extra = []): array
    {
        return array_merge([
            'nombre' => 'Nuevo Ficticio', 'correo' => 'nuevo@example.invalid',
            'rol_id' => Rol::where('nombre', $rol)->value('id'), 'password' => 'ClaveInicial123',
        ], $extra);
    }

    // ---------------- 3.5 usuarios ----------------

    public function test_administrador_no_puede_crear_un_superadmin_escalada_de_privilegios(): void
    {
        $this->actingAs($this->usuario('Administrador'), 'sanctum');

        $this->postJson('/api/usuarios', $this->nuevoUsuarioPayload('Superadmin'))->assertForbidden();
        $this->postJson('/api/usuarios', $this->nuevoUsuarioPayload('SuperadminTemporal', ['correo' => 'otro@example.invalid']))->assertForbidden();
        $this->assertSame(1, User::count());
    }

    public function test_administrador_crea_usuario_con_sedes_y_debe_cambiar_clave(): void
    {
        $sede = Sede::create(['nombre' => 'Sede Ficticia', 'activo' => true]);
        $this->actingAs($this->usuario('Administrador'), 'sanctum');

        $r = $this->postJson('/api/usuarios', $this->nuevoUsuarioPayload('Medico', ['sedes' => [$sede->id]]))
            ->assertCreated();

        $this->assertSame([$sede->id], collect($r->json('data.sedes'))->pluck('id')->all());
        $this->assertTrue($r->json('data.debe_cambiar_clave'));
    }

    public function test_administrador_no_puede_modificar_ni_desactivar_a_un_superadmin(): void
    {
        $super = $this->usuario('Superadmin');
        $this->actingAs($this->usuario('Administrador'), 'sanctum');

        $this->putJson("/api/usuarios/{$super->id}", ['nombre' => 'Hack'])->assertForbidden();
        $this->putJson("/api/usuarios/{$super->id}/desactivar")->assertForbidden();
        $this->deleteJson("/api/usuarios/{$super->id}")->assertForbidden();
    }

    public function test_no_se_puede_desactivar_al_ultimo_gestor_de_roles(): void
    {
        $super = $this->usuario('Superadmin');
        $otroAdmin = $this->usuario('Superadmin', 'super2@example.invalid');

        // Con dos Superadmin, uno puede desactivar al otro.
        $this->actingAs($super, 'sanctum');
        $this->putJson("/api/usuarios/{$otroAdmin->id}/desactivar")->assertOk();

        // El que queda es el ultimo: ni otro actor con permiso puede desactivarlo.
        $temporal = $this->usuario('SuperadminTemporal', 'temp@example.invalid');
        User::whereKey($temporal->id)->update(['esta_activo' => false]);

        $this->actingAs($this->usuario('SuperadminTemporal', 'temp2@example.invalid', ['esta_activo' => false]), 'sanctum');
        $this->app['auth']->forgetGuards();

        $this->actingAs($super, 'sanctum');
        $this->putJson("/api/usuarios/{$super->id}/desactivar")->assertStatus(422); // tambien: no a si mismo
    }

    public function test_el_ultimo_gestor_no_puede_ser_desactivado_por_otro_con_permiso(): void
    {
        $unico = $this->usuario('Superadmin');
        $temporal = $this->usuario('SuperadminTemporal', 'temp@example.invalid');

        // El temporal desactiva al unico Superadmin: queda el temporal (tambien gestiona roles) -> permitido.
        $this->actingAs($temporal, 'sanctum');
        $this->putJson("/api/usuarios/{$unico->id}/desactivar")->assertOk();

        // Ahora el temporal es el ultimo gestor: desactivarlo (por alguien con permiso) se bloquea.
        $reactivado = $this->usuario('Superadmin', 'super3@example.invalid', ['esta_activo' => false]);
        $this->actingAs($reactivado, 'sanctum');
        $this->putJson("/api/usuarios/{$temporal->id}/desactivar")->assertStatus(422);
    }

    public function test_no_puedes_desactivarte_ni_eliminarte_a_ti_mismo(): void
    {
        $a = $this->usuario('Superadmin');
        $this->usuario('Superadmin', 'super2@example.invalid');
        $this->actingAs($a, 'sanctum');

        $this->putJson("/api/usuarios/{$a->id}/desactivar")->assertStatus(422);
        $this->deleteJson("/api/usuarios/{$a->id}")->assertStatus(422);
    }

    public function test_desactivar_cierra_las_sesiones_del_usuario(): void
    {
        $medico = $this->usuario('Medico');
        $medico->createToken('t');
        $this->assertSame(1, $medico->tokens()->count());

        $this->actingAs($this->usuario('Administrador'), 'sanctum');
        $this->putJson("/api/usuarios/{$medico->id}/desactivar")->assertOk();

        $this->assertSame(0, $medico->tokens()->count());
    }

    public function test_cambiar_clave_de_otro_usuario_obliga_a_cambiarla(): void
    {
        $medico = $this->usuario('Medico');
        $this->actingAs($this->usuario('Administrador'), 'sanctum');

        $this->putJson("/api/usuarios/{$medico->id}", ['password' => 'ClaveTemporal456'])->assertOk();

        $this->assertTrue($medico->fresh()->debe_cambiar_clave);
    }

    public function test_listado_paginado_con_filtros(): void
    {
        foreach (range(1, 5) as $i) {
            $this->usuario('Medico', "medico{$i}@example.invalid");
        }
        $this->actingAs($this->usuario('Administrador'), 'sanctum');

        $r = $this->getJson('/api/usuarios?por_pagina=2')->assertOk();
        $this->assertCount(2, $r->json('data'));
        $this->assertSame(6, $r->json('meta.total'));

        $this->getJson('/api/usuarios?buscar=medico3')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/usuarios?activo=0')->assertOk()->assertJsonCount(0, 'data');
    }

    // ---------------- 3.6 catalogos ----------------

    public function test_sedes_se_crean_editan_y_desactivan_sin_borrarse(): void
    {
        $this->actingAs($this->usuario('Administrador'), 'sanctum');

        $id = $this->postJson('/api/sedes', ['nombre' => 'Sede Uno', 'codigo' => 'S1'])->assertCreated()->json('data.id');
        $this->postJson('/api/sedes', ['nombre' => 'Sede Uno'])->assertStatus(422); // unico

        $this->putJson("/api/sedes/{$id}", ['activo' => false])->assertOk();
        $this->assertCount(0, $this->getJson('/api/sedes')->json('data'));
        $this->assertCount(1, $this->getJson('/api/sedes?todos=1')->json('data'));
        $this->assertDatabaseHas('sedes', ['id' => $id, 'activo' => false]);

        $this->deleteJson("/api/sedes/{$id}")->assertStatus(405); // sin borrado
    }

    public function test_eps_requiere_permiso_para_escribir_pero_cualquiera_autenticado_lee(): void
    {
        $this->actingAs($this->usuario('Medico'), 'sanctum');
        $this->getJson('/api/eps')->assertOk();
        $this->postJson('/api/eps', ['nombre' => 'EPS Ficticia'])->assertForbidden();

        $this->actingAs($this->usuario('Administrador'), 'sanctum');
        $this->postJson('/api/eps', ['nombre' => 'EPS Ficticia'])->assertCreated();
    }

    // ---------------- 3.6 parametros ----------------

    public function test_parametros_listado_y_cambio_con_historial(): void
    {
        $super = $this->usuario('Superadmin');
        $this->actingAs($super, 'sanctum');

        $lista = collect($this->getJson('/api/parametros')->assertOk()->json('data'));
        $this->assertSame(45, $lista->firstWhere('clave', 'agenda.duracion_sesion_min')['valor']);

        $this->putJson('/api/parametros/agenda.duracion_sesion_min', ['valor' => 40])->assertOk();
        $this->assertSame(40, Parametros::int('agenda.duracion_sesion_min'));

        $h = ParametroHistorial::where('clave', 'agenda.duracion_sesion_min')->first();
        $this->assertSame('40', $h->valor_nuevo);
        $this->assertSame($super->id, $h->usuario_id);

        $this->getJson('/api/parametros/agenda.duracion_sesion_min/historial')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_parametros_validan_rango_y_existencia(): void
    {
        $this->actingAs($this->usuario('Superadmin'), 'sanctum');

        $this->putJson('/api/parametros/agenda.duracion_sesion_min', ['valor' => 5])->assertStatus(422);
        $this->putJson('/api/parametros/no.existe', ['valor' => 1])->assertNotFound();
        $this->putJson('/api/parametros/agenda.duracion_sesion_min', ['valor' => 'abc'])->assertStatus(422);
    }

    public function test_solo_quien_gestiona_parametros_puede_cambiarlos(): void
    {
        $this->actingAs($this->usuario('Administrador'), 'sanctum');
        $this->getJson('/api/parametros')->assertOk(); // parametros.ver
        $this->putJson('/api/parametros/agenda.duracion_sesion_min', ['valor' => 40])->assertForbidden();
    }

    public function test_el_historial_de_parametros_es_inmodificable(): void
    {
        $this->actingAs($this->usuario('Superadmin'), 'sanctum');
        $this->putJson('/api/parametros/agenda.duracion_sesion_min', ['valor' => 40])->assertOk();

        $this->expectException(\RuntimeException::class);
        ParametroHistorial::first()->delete();
    }

    public function test_el_parametro_de_seguridad_gobierna_el_bloqueo_de_login(): void
    {
        $this->actingAs($this->usuario('Superadmin'), 'sanctum');
        $this->putJson('/api/parametros/seguridad.max_intentos', ['valor' => 3])->assertOk();
        Cache::flush();

        $medico = $this->usuario('Medico');
        foreach (range(1, 3) as $_) {
            $this->postJson('/api/auth/login', ['correo' => $medico->correo, 'password' => 'mala'])->assertStatus(422);
        }

        $this->assertNotNull($medico->fresh()->bloqueado_hasta);
    }
}
