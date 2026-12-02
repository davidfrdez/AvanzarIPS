<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DocumentoIngreso;
use Illuminate\Database\Seeder;

/**
 * Checklist "documentos recibidos" del formato F1 (02-analisis-formatos.md, hoja INGRESO DE PACIENTES).
 * Idempotente: no cambia registros existentes; nombre, orden y activo se ajustan desde la API.
 */
class DocumentosIngresoSeeder extends Seeder
{
    private const DOCUMENTOS = [
        ['DOC_IDENTIDAD', 'Documento de identidad'],
        ['HISTORIA_CLINICA', 'Historia clínica'],
        ['RECOMENDACIONES', 'Recomendaciones médicas'],
        ['ORDEN_TRATAMIENTO', 'Orden médica de tratamiento'],
        ['ORDEN_SERVICIO_EPS', 'Orden de servicio EPS'],
        ['FOTOGRAFIA', 'Fotografía'],
        ['CARNET_EPS', 'Carnet EPS'],
        ['DIAGNOSTICO_PATOLOGICO', 'Diagnóstico patológico'],
        ['DOC_RESPONSABLE_1', 'Documento responsable 1'],
        ['DOC_RESPONSABLE_2', 'Documento responsable 2'],
        ['ORDEN_ESPECIALISTA', 'Orden de especialista'],
    ];

    public function run(): void
    {
        foreach (self::DOCUMENTOS as $i => [$codigo, $nombre]) {
            DocumentoIngreso::firstOrCreate(['codigo' => $codigo], ['nombre' => $nombre, 'orden' => ($i + 1) * 10, 'activo' => true]);
        }
    }
}
