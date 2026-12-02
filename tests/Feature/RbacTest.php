<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Permiso;
use App\Models\Rol;
use App\Models\User;
use App\Support\CatalogoPermisos;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    /** Rutas /api sin permiso por diseño (publicas o solo de sesion). */
    private const EXCEPCIONES = [
        'POST api/auth/login', 'POST api/password/forgot', 'POST api/password/validate', 'POST api/password/reset',
        'GET api/auth/me', 'POST api/auth/logout', 'POST api/auth/cambiar-password',
        'GET api/especialidades', 'GET api/sedes', 'GET api/eps', 'GET api/tipos-documento', 'GET api/cie10', 'GET api/documentos-ingreso',
        // Catalogos de rehabilitacion (4b.1): lectura para formularios, sin datos de pacientes.
        'GET api/areas-intervencion', 'GET api/canales-aprendizaje', 'GET api/niveles-funcionalidad', 'GET api/modalidades-horas', 'GET api/consultorios',
        // Dashboard: autenticado; cada bloque se filtra por permiso dentro del controlador.
        'GET api/dashboard/metrics',
        // Portal externo (Etapa 5): activacion publica con el codigo de la invitacion (throttle 5/min).
        'POST api/portal/activar',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class]);
    }

    private function usuarioConRol(string $rol): User
    {
        $u = (new User())->forceFill([
            'nombre' => "Ficticio {$rol}", 'correo' => strtolower($rol).'@example.invalid',
            'password' => 'ClaveSegura123', 'rol_id' => Rol::where('nombre', $rol)->value('id'), 'esta_activo' => true,
        ]);
        $u->save();

        return $u;
    }

    public function test_toda_ruta_api_protegida_declara_permiso_o_es_excepcion_explicita(): void
    {
        $sinPermiso = [];
        foreach (Route::getRoutes() as $ruta) {
            if (! str_starts_with($ruta->uri(), 'api/')) {
                continue;
            }
            $metodo = in_array('GET', $ruta->methods(), true) ? 'GET' : $ruta->methods()[0];
            $firma = "{$metodo} {$ruta->uri()}";
            $middlewares = implode('|', $ruta->gatherMiddleware());
            if (in_array($firma, self::EXCEPCIONES, true) || str_contains($middlewares, 'permiso:')) {
                continue;
            }
            $sinPermiso[] = $firma;
        }

        $this->assertSame([], $sinPermiso, 'Rutas /api sin permiso ni excepcion: '.implode(', ', $sinPermiso));
    }

    public function test_todas_las_claves_usadas_en_rutas_existen_en_el_catalogo(): void
    {
        foreach (Route::getRoutes() as $ruta) {
            foreach ($ruta->gatherMiddleware() as $m) {
                if (is_string($m) && str_starts_with($m, 'permiso:')) {
                    foreach (explode(',', substr($m, 8)) as $clave) {
                        $this->assertArrayHasKey($clave, CatalogoPermisos::PERMISOS, "Permiso desconocido: {$clave}");
                    }
                }
            }
        }
    }

    public function test_los_roles_base_solo_usan_permisos_del_catalogo(): void
    {
        foreach (CatalogoPermisos::ROLES as $rol => $claves) {
            foreach ($claves as $c) {
                $this->assertArrayHasKey($c, CatalogoPermisos::PERMISOS, "{$rol} usa permiso inexistente {$c}");
            }
        }
        $this->assertSame(count(CatalogoPermisos::PERMISOS), Permiso::count());
    }

    /** @return array<string, array{0: string, 1: string, 2: string, 3: bool}> rol, metodo, ruta, permitido */
    public static function matriz(): array
    {
        return [
            'admision lee pacientes' => ['Admision', 'GET', '/api/pacientes', true],
            'admision no ve auditoria' => ['Admision', 'GET', '/api/auditoria', false],
            'admision no ve historia clinica' => ['Admision', 'GET', '/api/historias-ingreso', false],
            'admision no crea usuarios' => ['Admision', 'POST', '/api/usuarios', false],
            'medico ve formularios clinicos' => ['Medico', 'GET', '/api/historias-ingreso', true],
            'medico no gestiona roles' => ['Medico', 'POST', '/api/roles', false],
            'medico no ve usuarios' => ['Medico', 'GET', '/api/usuarios', false],
            'medico no elimina pacientes' => ['Medico', 'DELETE', '/api/pacientes/1', false],
            'superadmin ve usuarios' => ['Superadmin', 'GET', '/api/usuarios', true],
            'superadmin ve auditoria' => ['Superadmin', 'GET', '/api/auditoria', true],
            'superadmin no lee clinica' => ['Superadmin', 'GET', '/api/historias-ingreso', false],
            'superadmin no lee pacientes' => ['Superadmin', 'GET', '/api/pacientes', false],
            'administrador no gestiona roles' => ['Administrador', 'POST', '/api/roles', false],
            'administrador no lee clinica' => ['Administrador', 'GET', '/api/historias-ingreso', false],
            'administrador ve usuarios' => ['Administrador', 'GET', '/api/usuarios', true],
            'auditor ve auditoria' => ['Auditor', 'GET', '/api/auditoria', true],
            'auditor no crea pacientes' => ['Auditor', 'POST', '/api/pacientes', false],
            'facturacion no ve auditoria' => ['Facturacion', 'GET', '/api/auditoria', false],
            'coordinador ve agenda' => ['Coordinador', 'GET', '/api/citas', true],
            'coordinador no registra terapias' => ['Coordinador', 'POST', '/api/terapias', false],
        ];
    }

    /** @dataProvider matriz */
    #[\PHPUnit\Framework\Attributes\DataProvider('matriz')]
    public function test_matriz_rol_por_ruta(string $rol, string $metodo, string $ruta, bool $permitido): void
    {
        $this->actingAs($this->usuarioConRol($rol), 'sanctum');
        $r = $this->json($metodo, $ruta, []);

        if ($permitido) {
            $this->assertNotSame(403, $r->getStatusCode(), "{$rol} deberia poder {$metodo} {$ruta}");
        } else {
            $r->assertForbidden();
        }
    }

    public function test_sin_token_las_rutas_protegidas_devuelven_401(): void
    {
        $this->getJson('/api/pacientes')->assertUnauthorized();
        $this->getJson('/api/roles')->assertUnauthorized();
        $this->getJson('/api/especialidades')->assertUnauthorized();
    }

    public function test_me_devuelve_permisos_efectivos(): void
    {
        $this->actingAs($this->usuarioConRol('Auditor'), 'sanctum');
        $r = $this->getJson('/api/auth/me')->assertOk();
        $this->assertEqualsCanonicalizing(CatalogoPermisos::ROLES['Auditor'], $r->json('data.permisos'));
    }

    public function test_gestion_de_roles_por_api_y_proteccion_de_superadmin(): void
    {
        $this->actingAs($this->usuarioConRol('Superadmin'), 'sanctum');

        $nuevo = $this->postJson('/api/roles', ['nombre' => 'Rol Ficticio', 'permisos' => ['pacientes.ver']])
            ->assertCreated()->json('data');
        $this->assertSame(['pacientes.ver'], $nuevo['permisos']);

        $this->putJson("/api/roles/{$nuevo['id']}", ['permisos' => ['pacientes.ver', 'agenda.ver']])
            ->assertOk()->assertJsonCount(2, 'data.permisos');

        $this->assertDatabaseHas('auditoria_cambios', ['nombre_tabla' => 'roles', 'registro_id' => $nuevo['id']]);

        $super = Rol::where('nombre', 'Superadmin')->first();
        $this->putJson("/api/roles/{$super->id}", ['permisos' => ['usuarios.ver']])->assertStatus(422);
        $this->putJson("/api/roles/{$super->id}", ['nombre' => 'Otro'])->assertStatus(422);
        $this->postJson('/api/roles', ['nombre' => 'X', 'permisos' => ['no.existe']])->assertStatus(422);
    }

    public function test_el_seeder_de_permisos_no_quita_asignaciones_manuales(): void
    {
        $rol = Rol::where('nombre', 'Auditor')->first();
        $rol->permisos()->attach(Permiso::where('vista', 'pacientes.ver')->value('id'));

        $this->seed(PermisoRolSeeder::class);

        $this->assertTrue($rol->fresh()->permisos->pluck('vista')->contains('pacientes.ver'));
    }
}
