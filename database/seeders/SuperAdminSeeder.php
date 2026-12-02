<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Especialidad;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crea el Super Administrador inicial desde variables de entorno:
 *   SUPERADMIN_EMAIL, SUPERADMIN_PASSWORD, SUPERADMIN_NAME (opcional).
 *
 * - Sin valores por defecto: si faltan, no crea nada (y lo avisa).
 * - Idempotente: si ya existe un usuario con ese correo NO lo modifica.
 * - Obliga a cambiar la clave en el primer ingreso.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $correo = (string) env('SUPERADMIN_EMAIL', '');
        $clave = (string) env('SUPERADMIN_PASSWORD', '');

        if ($correo === '' || $clave === '') {
            $this->command?->warn('SuperAdminSeeder: defina SUPERADMIN_EMAIL y SUPERADMIN_PASSWORD para crear el Super Admin. No se creó ninguno.');

            return;
        }

        $validador = Validator::make(
            ['correo' => $correo, 'password' => $clave],
            ['correo' => ['email:rfc'], 'password' => [Password::min(12)->mixedCase()->numbers()->symbols()]]
        );

        if ($validador->fails()) {
            $this->command?->error('SuperAdminSeeder: correo o contraseña no cumplen la política (mín. 12 caracteres, mayúscula, minúscula, número y símbolo). No se creó ningún usuario.');

            return;
        }

        if (User::withTrashed()->where('correo', $correo)->exists()) {
            $this->command?->info('SuperAdminSeeder: ya existe un usuario con ese correo; no se modificó.');

            return;
        }

        $rol = Rol::firstOrCreate(['nombre' => 'Superadmin']);
        $especialidad = Especialidad::query()->orderBy('id')->first();

        $usuario = new User();
        $usuario->forceFill([
            'nombre' => (string) env('SUPERADMIN_NAME', 'Super Administrador'),
            'correo' => $correo,
            'password' => $clave, // cast 'hashed'
            'rol_id' => $rol->id,
            'especialidad_id' => $especialidad?->id,
            'esta_activo' => true,
            'debe_cambiar_clave' => true,
        ])->save();

        $this->command?->info('SuperAdminSeeder: Super Admin creado; deberá cambiar la contraseña al ingresar.');
    }
}
