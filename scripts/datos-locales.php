<?php

declare(strict_types=1);

/**
 * Datos FICTICIOS minimos para probar la plataforma en un equipo de desarrollo (guia GUIA-LOCAL.md).
 *
 * Crea, si no existen: una sede "Sede local ficticia", una EPS "EPS ficticia" y un usuario por rol interno
 * (Admision, Coordinador, Medico, Especialista, Facturacion, Auditor, Administrador), todos con la sede asignada,
 * documento y profesion ficticios (para poder firmar) y correo @example.invalid.
 *
 * Las claves se generan al azar y se imprimen UNA sola vez en la consola: no quedan en el repositorio ni en archivos.
 * Si un usuario ya existe, no se cambia su clave (use --reiniciar-claves para generar claves nuevas).
 *
 * Se niega a correr si APP_ENV no es "local". Uso, desde AvanzarIPS y despues de "php artisan migrate --seed":
 *   php scripts/datos-locales.php
 *   php scripts/datos-locales.php --reiniciar-claves
 */

use App\Models\Eps;
use App\Models\Rol;
use App\Models\Sede;
use App\Models\User;
use Illuminate\Support\Str;

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

if (app()->environment() !== 'local') {
    fwrite(STDERR, "Este script solo corre con APP_ENV=local (entorno actual: ".app()->environment().").\n");
    exit(1);
}

$reiniciar = in_array('--reiniciar-claves', $argv, true);

$sede = Sede::firstOrCreate(['codigo' => 'LOCAL'], ['nombre' => 'Sede local ficticia', 'activo' => true]);
Eps::firstOrCreate(['codigo' => 'EPSF'], ['nombre' => 'EPS ficticia', 'activo' => true]);

$roles = ['Administrador', 'Admision', 'Coordinador', 'Medico', 'Especialista', 'Facturacion', 'Auditor'];
$filas = [];
$documento = 9800100000;

foreach ($roles as $nombreRol) {
    $rolId = Rol::where('nombre', $nombreRol)->value('id');
    if (! $rolId) {
        fwrite(STDERR, "No existe el rol {$nombreRol}: ejecute antes php artisan migrate --seed.\n");
        exit(1);
    }

    $correo = Str::lower($nombreRol).'.local@example.invalid';
    $usuario = User::where('correo', $correo)->first();
    $clave = null;

    if (! $usuario || $reiniciar) {
        $clave = Str::password(16);
    }

    $usuario ??= new User();
    $datos = [
        'nombre' => "{$nombreRol} ficticio local",
        'correo' => $correo,
        'rol_id' => $rolId,
        'esta_activo' => true,
        'debe_cambiar_clave' => false,
        'documento_identidad' => (string) $documento++,
        'profesion' => in_array($nombreRol, ['Medico', 'Especialista'], true) ? 'Profesional ficticio' : null,
    ];
    if ($clave !== null) {
        $datos['password'] = $clave;
    }
    $usuario->forceFill($datos)->save();
    $usuario->sedes()->syncWithoutDetaching([$sede->id]);

    $filas[] = [$nombreRol, $correo, $clave ?? '(sin cambios)'];
}

echo "Sede: {$sede->nombre} | EPS: EPS ficticia\n\n";
echo str_pad('Rol', 15).str_pad('Correo', 40)."Clave (solo se muestra ahora)\n";
foreach ($filas as [$rol, $correo, $clave]) {
    echo str_pad($rol, 15).str_pad($correo, 40).$clave."\n";
}
echo "\nGuarde las claves en un lugar seguro de su equipo. Son de desarrollo: no las use en otro entorno.\n";
