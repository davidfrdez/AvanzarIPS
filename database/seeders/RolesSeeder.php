<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Rol;
use App\Support\CatalogoPermisos;
use Illuminate\Database\Seeder;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        // Orden estable: los 3 primeros conservan los ids historicos (CitaSeeder usa rol_id 2 = Medico).
        foreach (CatalogoPermisos::ROLES_SISTEMA as $nombre) {
            $rol = Rol::firstOrCreate(['nombre' => $nombre]);
            $rol->forceFill(['es_sistema' => true])->save();
        }
    }
}
