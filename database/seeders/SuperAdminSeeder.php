<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Crea un usuario SuperAdmin para pruebas / desarrollo / demos.
 *
 * El rol "SuperAdmin" hace bypass de TODOS los permisos del sistema en
 * `User::tienePermiso()`. Sirve para:
 *  - Probar el frontend completo sin tener que asignar permisos uno a uno.
 *  - Demos al cliente donde se necesita ver todas las pantallas/widgets.
 *  - Desarrollo local sin tropezarse con 403.
 *
 * Uso: php artisan db:seed --class=SuperAdminSeeder
 *
 * Credenciales:
 *   correo:    super@avanzar.test
 *   password:  super1234
 *
 * ⚠️ NO USAR EN PRODUCCIÓN con datos reales. Eliminar/desactivar antes
 *    de salir a internet o cambiar la password por una segura.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $rol = Rol::where('nombre', 'SuperAdmin')->first();
        if (! $rol) {
            $this->command?->error('Rol "SuperAdmin" no existe. Corre RolesSeeder primero.');
            return;
        }

        User::updateOrCreate(
            ['correo' => 'super@avanzar.test'],
            [
                'nombre'          => 'Super Admin (Test/Dev)',
                'rol_id'          => $rol->id,
                'especialidad_id' => null,
                'password'        => Hash::make('super1234'),
                'esta_activo'     => true,
            ]
        );

        $this->command?->info('SuperAdmin creado: super@avanzar.test / super1234');
        $this->command?->warn('⚠️  No usar en producción. Bypass total de permisos.');
    }
}
