<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\TipoDocumento;
use Illuminate\Database\Seeder;

/**
 * Tipos de documento de `05-modelo-datos.md` (3.2). Idempotente: no cambia los registros existentes,
 * asi que ajustes hechos desde la API (nombre, activo) se conservan.
 * El tipo PROV es el marcador de "sin documento" decidido para N9; su codigo y nombre son editables.
 */
class TiposDocumentoSeeder extends Seeder
{
    private const TIPOS = [
        ['CC', 'Cédula de ciudadanía', false],
        ['TI', 'Tarjeta de identidad', false],
        ['RC', 'Registro civil', false],
        ['CE', 'Cédula de extranjería', false],
        ['PA', 'Pasaporte', false],
        ['PE', 'Permiso especial de permanencia', false],
        ['PROV', 'Sin documento (provisional, pendiente de actualizar)', true],
    ];

    public function run(): void
    {
        foreach (self::TIPOS as [$codigo, $nombre, $provisional]) {
            TipoDocumento::firstOrCreate(['codigo' => $codigo], ['nombre' => $nombre, 'es_provisional' => $provisional, 'activo' => true]);
        }
    }
}
