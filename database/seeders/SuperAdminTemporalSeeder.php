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
 * Cuenta TEMPORAL con acceso a absolutamente todo (rol SuperadminTemporal: todos los permisos).
 * Variables: SUPERADMIN_TEMP_EMAIL, SUPERADMIN_TEMP_PASSWORD, SUPERADMIN_TEMP_DIAS (def. 30), SUPERADMIN_TEMP_NAME.
 *
 * - Sin valores por defecto de credenciales: si faltan, no crea nada.
 * - Idempotente: si el correo ya existe no lo modifica.
 * - Vence a los N dias (acceso_expira_at) y obliga a cambiar la clave al primer ingreso.
 * - Toda accion queda en la auditoria. Desactivarla: PUT /api/usuarios/{id}/desactivar.
 */
class SuperAdminTemporalSeeder extends Seeder
{
    public function run(): void
    {
        $correo = (string) env('SUPERADMIN_TEMP_EMAIL', '');
        $clave = (string) env('SUPERADMIN_TEMP_PASSWORD', '');

        if ($correo === '' || $clave === '') {
            $this->command?->info('SuperAdminTemporalSeeder: omitido (defina SUPERADMIN_TEMP_EMAIL y SUPERADMIN_TEMP_PASSWORD para crearlo).');

            return;
        }

        $validador = Validator::make(
            ['correo' => $correo, 'password' => $clave],
            ['correo' => ['email:rfc'], 'password' => [Password::min(12)->mixedCase()->numbers()->symbols()]]
        );

        if ($validador->fails()) {
            $this->command?->error('SuperAdminTemporalSeeder: correo o contraseña inválidos (mín. 12 caracteres con mayúscula, minúscula, número y símbolo). No se creó nada.');

            return;
        }

        if (User::withTrashed()->where('correo', $correo)->exists()) {
            $this->command?->info('SuperAdminTemporalSeeder: ya existe un usuario con ese correo; no se modificó.');

            return;
        }

        $dias = max(1, (int) env('SUPERADMIN_TEMP_DIAS', 30));
        $rol = Rol::firstOrCreate(['nombre' => 'SuperadminTemporal']);
        $rol->forceFill(['es_sistema' => true])->save();

        (new User())->forceFill([
            'nombre' => (string) env('SUPERADMIN_TEMP_NAME', 'Superadmin Temporal'),
            'correo' => $correo,
            'password' => $clave, // cast 'hashed'
            'rol_id' => $rol->id,
            'especialidad_id' => Especialidad::query()->orderBy('id')->value('id'),
            'esta_activo' => true,
            'debe_cambiar_clave' => true,
            'acceso_expira_at' => now()->addDays($dias),
        ])->save();

        // Asegura que el rol tenga todos los permisos aunque este seeder corra aislado.
        $this->call([PermisosSeeder::class, PermisoRolSeeder::class]);

        $this->command?->warn("SuperAdminTemporalSeeder: cuenta creada con acceso total; vence en {$dias} días y exige cambio de clave al ingresar.");
    }
}
