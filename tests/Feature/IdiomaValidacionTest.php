<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * Mensajes de validacion en espanol (decision 86, A42). El frontend los muestra debajo de cada campo, asi que con
 * APP_LOCALE=es deben salir en espanol y con el nombre legible del campo. Datos ficticios.
 */
class IdiomaValidacionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        App::setLocale('es');
    }

    public function test_los_mensajes_de_la_api_salen_en_espanol(): void
    {
        $r = $this->postJson('/api/auth/login', []);

        $r->assertStatus(422);
        $this->assertSame('El campo correo es obligatorio.', $r->json('errors.correo.0') ?? $r->json('errores.correo.0'));
        $this->assertSame('El campo contraseña es obligatorio.', $r->json('errors.password.0') ?? $r->json('errores.password.0'));
    }

    public function test_usa_el_nombre_legible_tambien_en_las_filas_de_una_lista(): void
    {
        $v = Validator::make(
            ['objetivos' => [['actividad' => '']], 'horas_autorizadas' => 0],
            ['objetivos.*.actividad' => ['required'], 'horas_autorizadas' => ['integer', 'min:1']],
        );

        $this->assertSame('El campo actividad es obligatorio.', $v->errors()->first('objetivos.0.actividad'));
        $this->assertSame('El campo horas autorizadas debe ser al menos 1.', $v->errors()->first('horas_autorizadas'));
    }

    public function test_cada_regla_del_ingles_tiene_su_traduccion(): void
    {
        $en = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $es = require base_path('lang/es/validation.php');

        $faltan = array_diff(array_keys($en), array_keys($es));
        $this->assertSame([], array_values($faltan), 'Reglas sin traducir: '.implode(', ', $faltan));
    }
}
