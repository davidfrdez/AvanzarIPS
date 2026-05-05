<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Especialidad;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Crea 10 médicos de demo distribuidos entre las especialidades existentes.
 *
 * Uso: php artisan db:seed --class=DemoMedicosSeeder
 * Password: demo1234. Correos: medico01@avanzar.test ... medico10@avanzar.test
 */
class DemoMedicosSeeder extends Seeder
{
    public function run(): void
    {
        $rolMedico = Rol::where('nombre', 'Medico')->first();
        if (! $rolMedico) {
            $this->command?->error('Rol "Medico" no existe. Corre RolesSeeder primero.');
            return;
        }

        $especialidades = Especialidad::query()->where('nombre', '!=', 'Sin especificar')->pluck('id')->all();
        if (count($especialidades) === 0) {
            $especialidades = Especialidad::query()->pluck('id')->all();
        }

        $nombres = [
            'Carlos Ramírez', 'María González', 'Luis Hernández', 'Ana Torres',
            'Diego Vargas', 'Laura Pérez', 'Andrés Mejía', 'Catalina Ruiz',
            'Felipe Castro', 'Daniela Ortiz',
        ];

        foreach ($nombres as $i => $nombre) {
            $correo = sprintf('medico%02d@avanzar.test', $i + 1);
            User::updateOrCreate(
                ['correo' => $correo],
                [
                    'nombre'          => $nombre,
                    'rol_id'          => $rolMedico->id,
                    'especialidad_id' => $especialidades[$i % count($especialidades)],
                    'password'        => Hash::make('demo1234'),
                    'esta_activo'     => true,
                ]
            );
        }

        $this->command?->info('10 médicos demo creados (medico01..medico10@avanzar.test / demo1234).');
    }
}
