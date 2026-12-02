<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Permiso;
use App\Support\CatalogoPermisos;
use Illuminate\Database\Seeder;

class PermisosSeeder extends Seeder
{
    public function run(): void
    {
        foreach (CatalogoPermisos::PERMISOS as $clave => [$nombre, $descripcion]) {
            Permiso::updateOrCreate(
                ['vista' => $clave],
                ['nombre' => $nombre, 'descripcion' => $descripcion]
            );
        }
    }
}
