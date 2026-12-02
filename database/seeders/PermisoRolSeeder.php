<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permiso;
use App\Models\Rol;
use App\Support\CatalogoPermisos;
use Illuminate\Database\Seeder;

/**
 * Asignacion BASE de permisos por rol. Es aditiva: solo agrega lo que falta y NUNCA
 * quita asignaciones hechas desde la API/UI de roles (el seeder anterior vaciaba la tabla).
 */
class PermisoRolSeeder extends Seeder
{
    public function run(): void
    {
        $permisos = Permiso::pluck('id', 'vista');

        $asignacion = CatalogoPermisos::ROLES + [CatalogoPermisos::ROL_ACCESO_TOTAL => array_keys(CatalogoPermisos::PERMISOS)];

        foreach ($asignacion as $nombreRol => $claves) {
            $rol = Rol::where('nombre', $nombreRol)->first();
            if (! $rol) {
                continue;
            }

            $ids = collect($claves)->map(fn ($c) => $permisos[$c] ?? null)->filter()->all();
            $rol->permisos()->syncWithoutDetaching($ids);
        }
    }
}
