<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Especialidad;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Usuario profesional FICTICIO solo para desarrollo local (necesario para CitaSeeder).
 * - Solo corre si APP_ENV es local/testing y SEED_DEMO_USERS=true.
 * - La contraseña es aleatoria, se muestra una vez en consola y nunca se guarda en el repo.
 * - No toca cuentas existentes.
 */
class UsuariosSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing']) || ! filter_var(env('SEED_DEMO_USERS', false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->info('UsuariosSeeder: omitido (use SEED_DEMO_USERS=true solo en entorno local).');

            return;
        }

        $rol = Rol::where('nombre', 'Medico')->first();
        $correo = 'profesional.demo@example.invalid';

        if (! $rol || User::withTrashed()->where('correo', $correo)->exists()) {
            return;
        }

        $clave = Str::password(16);
        $especialidad = Especialidad::where('nombre', 'LIKE', '%Fisio%')->first() ?? Especialidad::query()->orderBy('id')->first();

        (new User())->forceFill([
            'nombre' => 'Profesional Demo (ficticio)',
            'correo' => $correo,
            'password' => $clave,
            'rol_id' => $rol->id,
            'especialidad_id' => $especialidad?->id,
            'esta_activo' => true,
        ])->save();

        $this->command?->warn("Usuario demo creado: {$correo} / {$clave}  (solo desarrollo; anótela ahora, no se vuelve a mostrar)");
    }
}
