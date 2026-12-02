<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\User;
use Database\Seeders\PermisoRolSeeder;
use Database\Seeders\PermisosSeeder;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CookieSesionTest extends TestCase
{
    use RefreshDatabase;

    private const CLAVE = 'ClaveSegura123';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolesSeeder::class, PermisosSeeder::class, PermisoRolSeeder::class]);
        config(['seguridad.token_en_respuesta' => false]);

        (new User())->forceFill([
            'nombre' => 'Ficticio', 'correo' => 'cookie@example.invalid', 'password' => self::CLAVE,
            'rol_id' => Rol::where('nombre', 'Medico')->value('id'), 'esta_activo' => true,
        ])->save();
    }

    private function ingresar(): TestResponse
    {
        return $this->postJson('/api/auth/login', ['correo' => 'cookie@example.invalid', 'password' => self::CLAVE]);
    }

    /** Peticion como la haria el navegador: la cookie viaja en la peticion, sin encabezado Authorization. */
    private function conCookie(string $metodo, string $ruta, string $token, bool $ajax = true): TestResponse
    {
        $servidor = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];
        if ($ajax) {
            $servidor['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
        }

        return $this->call($metodo, $ruta, [], ['avanzar_token' => $token], [], $servidor);
    }

    public function test_el_login_entrega_el_token_solo_en_cookie_httponly(): void
    {
        $r = $this->ingresar()->assertOk();

        $this->assertNull($r->json('data.token'));
        $cookie = $r->getCookie('avanzar_token', false);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertSame('lax', $cookie->getSameSite());
    }

    public function test_la_cookie_autentica_lecturas_y_escrituras_con_encabezado_ajax(): void
    {
        $token = $this->ingresar()->getCookie('avanzar_token', false)->getValue();

        $this->conCookie('GET', '/api/auth/me', $token, false)->assertOk();
        $this->conCookie('POST', '/api/auth/logout', $token)->assertOk();
    }

    public function test_una_escritura_con_cookie_sin_encabezado_ajax_no_autentica(): void
    {
        $token = $this->ingresar()->getCookie('avanzar_token', false)->getValue();

        $this->conCookie('POST', '/api/auth/logout', $token, false)->assertUnauthorized();
    }

    public function test_el_logout_borra_la_cookie(): void
    {
        $token = $this->ingresar()->getCookie('avanzar_token', false)->getValue();

        $r = $this->conCookie('POST', '/api/auth/logout', $token)->assertOk();

        $this->assertTrue($r->getCookie('avanzar_token', false)->isCleared());
    }
}
