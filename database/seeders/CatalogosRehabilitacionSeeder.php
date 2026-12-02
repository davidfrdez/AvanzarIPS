<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AreaIntervencion;
use App\Models\ModalidadHoras;
use App\Models\NivelFuncionalidad;
use Illuminate\Database\Seeder;

/**
 * Catalogos base de rehabilitacion (4b.1). Idempotente: no cambia registros existentes.
 * - Areas: las 5 hojas de area de F2 (02-analisis-formatos.md).
 * - Funcionalidad: Alta / Media / Baja (hoja FUNCIONALIDAD de F2).
 * - Modalidades: 20, 40 y 60 h/mes (decision 49; 30/32 pendientes de N5).
 * Los objetivos y los canales (con su texto) se cargan con `catalogos:importar-objetivos`.
 */
class CatalogosRehabilitacionSeeder extends Seeder
{
    /** codigo (= nombre de la hoja de F2) => nombre */
    public const AREAS = [
        'COGNITIVO' => 'Cognitivo',
        'CONDUCTUAL' => 'Conductual',
        'FISIOTERAPIA' => 'Fisioterapia',
        'OCUPACIONAL' => 'Terapia ocupacional',
        'FONOAUDIOLOGIA' => 'Fonoaudiología',
    ];

    public function run(): void
    {
        $i = 0;
        foreach (self::AREAS as $codigo => $nombre) {
            AreaIntervencion::firstOrCreate(['codigo' => $codigo], ['nombre' => $nombre, 'orden' => (++$i) * 10, 'activo' => true]);
        }

        foreach (['ALTA', 'MEDIA', 'BAJA'] as $j => $nombre) {
            NivelFuncionalidad::firstOrCreate(['nombre' => $nombre], ['orden' => ($j + 1) * 10, 'activo' => true]);
        }

        foreach ([20, 40, 60] as $horas) {
            ModalidadHoras::firstOrCreate(['horas_mes' => $horas], ['nombre' => "{$horas} horas/mes", 'activo' => true]);
        }
    }
}
