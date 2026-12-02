<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ConsentimientoPlantilla;
use Illuminate\Database\Seeder;

/**
 * Plantillas de consentimiento identificadas en F1 y en la reunion (HC-04): 3 en Rehabilitacion + autorizacion de
 * datos (comun). SE CREAN SIN TEXTO NI VERSIONES (N10): no se pueden firmar hasta que el cliente entregue el texto
 * vigente y se publique una version. Cuantas aplican en Consulta Externa sigue pendiente (N10).
 * Idempotente: no cambia registros existentes.
 */
class ConsentimientoPlantillasSeeder extends Seeder
{
    private const PLANTILLAS = [
        ['CONS_TRATAMIENTO', 'Consentimiento de tratamiento', 'rehabilitacion'],
        ['CONS_REVISION_VISUAL', 'Revisión visual / valoración de ingreso a terapia', 'rehabilitacion'],
        ['CONS_FOTOGRAFIAS', 'Autorización de fotografías y video', 'rehabilitacion'],
        ['AUT_DATOS', 'Autorización de tratamiento de datos personales', null],
    ];

    public function run(): void
    {
        foreach (self::PLANTILLAS as [$codigo, $nombre, $servicio]) {
            ConsentimientoPlantilla::firstOrCreate(['codigo' => $codigo], ['nombre' => $nombre, 'servicio' => $servicio, 'activo' => true]);
        }
    }
}
