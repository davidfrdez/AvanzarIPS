<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Paciente;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Crea 100 pacientes de demo con datos sintéticos pero realistas.
 *
 * Uso: php artisan db:seed --class=DemoPacientesSeeder
 * Salta cédulas que ya existen (no duplica). Cédulas demo: 9000000001..9000000100.
 */
class DemoPacientesSeeder extends Seeder
{
    public function run(): void
    {
        $nombres = [
            'Sofía', 'Mateo', 'Valentina', 'Sebastián', 'Isabella', 'Santiago', 'Camila', 'Daniel',
            'Mariana', 'Samuel', 'Lucía', 'Tomás', 'Emma', 'Martín', 'Antonia', 'Benjamín',
            'Renata', 'Gabriel', 'Emilia', 'Joaquín',
        ];
        $apellidos = [
            'García', 'Rodríguez', 'Martínez', 'Hernández', 'López', 'González', 'Pérez', 'Sánchez',
            'Ramírez', 'Torres', 'Flores', 'Rivera', 'Gómez', 'Díaz', 'Reyes', 'Cruz',
            'Morales', 'Ortiz', 'Gutiérrez', 'Vargas',
        ];
        $eps = ['Sura', 'Sanitas', 'Famisanar', 'Compensar', 'Salud Total', 'Nueva EPS', 'Coomeva'];
        $barrios = ['Chapinero', 'Usaquén', 'Suba', 'Engativá', 'Kennedy', 'Bosa', 'Fontibón'];
        $sexos = ['M', 'F'];
        $tipos = ['CC', 'TI', 'RC'];

        $created = 0;
        for ($i = 1; $i <= 100; $i++) {
            $cedula = sprintf('900000%04d', $i);
            if (Paciente::where('cedula', $cedula)->exists()) {
                continue;
            }

            $edad = random_int(3, 75);
            $fechaNac = Carbon::now()
                ->subYears($edad)
                ->subDays(random_int(0, 364))
                ->format('Y-m-d');

            Paciente::create([
                'tipo_documento'         => $tipos[array_rand($tipos)],
                'cedula'                 => $cedula,
                'nombres'                => $nombres[array_rand($nombres)],
                'apellidos'              => $apellidos[array_rand($apellidos)] . ' ' . $apellidos[array_rand($apellidos)],
                'fecha_nacimiento'       => $fechaNac,
                'sexo'                   => $sexos[array_rand($sexos)],
                'direccion'              => 'Cra ' . random_int(1, 130) . ' # ' . random_int(1, 99) . '-' . random_int(1, 99),
                'barrio'                 => $barrios[array_rand($barrios)],
                'telefono'               => '300' . random_int(1000000, 9999999),
                'eps'                    => $eps[array_rand($eps)],
                'regimen_salud'          => random_int(0, 1) ? 'Contributivo' : 'Subsidiado',
                'nombre_responsable'     => 'Tutor ' . $i,
                'telefono_responsable'   => '301' . random_int(1000000, 9999999),
                'parentesco_responsable' => $edad < 18 ? 'Madre' : 'Cónyuge',
                'esta_activo'            => true,
            ]);
            $created++;
        }

        $this->command?->info("$created pacientes demo creados (cédulas 9000000001..9000000100).");
    }
}
