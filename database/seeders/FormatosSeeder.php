<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Formato;
use App\Models\FormatoVersion;
use App\Models\HcDocumento;
use Illuminate\Database\Seeder;

/**
 * Formatos clinicos iniciales, version 1. Idempotente: si un formato ya tiene versiones no se toca;
 * los cambios se hacen creando una version nueva desde la API.
 *
 * - HC_INGRESO (HC-02): secciones de la hoja HISTORIA CLINICA de F1 (02-analisis-formatos.md). Los datos personales
 *   y del acompanante salen del paciente y sus responsables; los del profesional, del sello de firma.
 *   A VALIDAR (decision 42): campos obligatorios y la lista de "origen" (15 causas externas de RIPS).
 * - VALORACION_AREA (REH-01, 4b.2): junta de valoracion inicial, un documento por area, en texto libre
 *   (reunion 2: "los campos de objetivos de la valoracion se redactan en texto libre"). A VALIDAR (decision 52):
 *   las secciones y cual es obligatoria.
 */
class FormatosSeeder extends Seeder
{
    public const CODIGO_HC_INGRESO = 'HC_INGRESO';

    public const CODIGO_VALORACION_AREA = 'VALORACION_AREA';

    /**
     * CONSULTA_EXTERNA (CEX-02, 4c.2, decision 60 C2): se crea SIN version. Los campos salen del "Formato consulta
     * especialista" que entregue el cliente (N1); hasta publicarlos no se puede registrar una consulta.
     */
    public const CODIGO_CONSULTA_EXTERNA = 'CONSULTA_EXTERNA';

    private const ORIGENES = [
        'Accidente de trabajo', 'Accidente de tránsito', 'Accidente rábico', 'Accidente ofídico',
        'Otro tipo de accidente', 'Evento catastrófico', 'Lesión por agresión', 'Lesión autoinfligida',
        'Sospecha de maltrato físico', 'Sospecha de abuso sexual', 'Sospecha de violencia sexual',
        'Sospecha de maltrato emocional', 'Enfermedad general', 'Enfermedad profesional', 'Otra',
    ];

    public function run(): void
    {
        $largo = fn (string $clave, string $etiqueta, bool $req = false) => ['clave' => $clave, 'etiqueta' => $etiqueta, 'tipo' => 'texto_largo', 'requerido' => $req];

        $this->formato(self::CODIGO_HC_INGRESO, 'Historia clínica de ingreso', HcDocumento::TIPO_INGRESO_CLINICO, null, [
            ['clave' => 'motivo', 'titulo' => 'Motivo de consulta', 'campos' => [$largo('motivo_consulta', 'Motivo de consulta', true)]],
            ['clave' => 'anamnesis', 'titulo' => 'Anamnesis', 'campos' => [
                $largo('anamnesis', 'Anamnesis', true),
                $largo('enfermedad_actual', 'Enfermedad actual / diagnóstico'),
            ]],
            ['clave' => 'antecedentes', 'titulo' => 'Antecedentes', 'campos' => [
                $largo('personales', 'Personales'), $largo('familiares', 'Familiares'),
                $largo('quirurgicos', 'Quirúrgicos'), $largo('patologicos', 'Patológicos'),
                $largo('farmacologicos', 'Farmacológicos'), $largo('ginecologicos', 'Ginecológicos'),
            ]],
            ['clave' => 'impresion', 'titulo' => 'Impresión diagnóstica', 'campos' => [
                ['clave' => 'diagnostico_principal', 'etiqueta' => 'Diagnóstico principal (CIE-10)', 'tipo' => 'cie10', 'requerido' => true],
                $largo('impresion_diagnostica', 'Impresión diagnóstica'),
            ]],
            ['clave' => 'origen', 'titulo' => 'Origen de la enfermedad o accidente', 'campos' => [
                ['clave' => 'origen', 'etiqueta' => 'Origen', 'tipo' => 'opcion', 'opciones' => self::ORIGENES, 'requerido' => true],
            ]],
            ['clave' => 'observaciones', 'titulo' => 'Observaciones', 'campos' => [$largo('observaciones', 'Observaciones')]],
            ['clave' => 'conducta', 'titulo' => 'Conducta o plan de tratamiento', 'campos' => [$largo('conducta', 'Conducta o plan de tratamiento', true)]],
            ['clave' => 'pronostico', 'titulo' => 'Pronóstico', 'campos' => [$largo('pronostico', 'Pronóstico')]],
        ]);

        $this->formato(self::CODIGO_VALORACION_AREA, 'Valoración inicial por área', HcDocumento::TIPO_VALORACION_AREA, 'rehabilitacion', [
            ['clave' => 'valoracion', 'titulo' => 'Valoración', 'campos' => [$largo('valoracion', 'Valoración del área (texto libre)', true)]],
            ['clave' => 'objetivos', 'titulo' => 'Objetivos propuestos', 'campos' => [$largo('objetivos_propuestos', 'Objetivos propuestos (texto libre)')]],
            ['clave' => 'observaciones', 'titulo' => 'Observaciones', 'campos' => [$largo('observaciones', 'Observaciones')]],
        ]);

        // Sin version: no se inventan los campos de la consulta (N1).
        Formato::firstOrCreate(['codigo' => self::CODIGO_CONSULTA_EXTERNA], [
            'nombre' => 'Consulta externa (especialista)', 'tipo_documento' => HcDocumento::TIPO_CONSULTA_EXTERNA,
            'servicio' => 'consulta_externa', 'activo' => true,
        ]);
    }

    /** @param  list<array<string, mixed>>  $secciones */
    private function formato(string $codigo, string $nombre, string $tipo, ?string $servicio, array $secciones): void
    {
        $formato = Formato::firstOrCreate(['codigo' => $codigo], [
            'nombre' => $nombre, 'tipo_documento' => $tipo, 'servicio' => $servicio, 'activo' => true,
        ]);

        if ($formato->versiones()->exists()) {
            return;
        }

        FormatoVersion::create([
            'formato_id' => $formato->id,
            'version' => 1,
            'estado' => FormatoVersion::PUBLICADA,
            'publicada_at' => now(),
            'esquema' => ['secciones' => $secciones],
        ]);
    }
}
