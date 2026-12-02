<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Formato;
use App\Models\FormatoVersion;
use Illuminate\Database\Seeder;

/**
 * Formato "Historia clinica de ingreso" (HC-02), version 1, con las secciones de la hoja HISTORIA CLINICA del
 * formato F1 (02-analisis-formatos.md). Los datos personales y del acompanante salen del paciente y sus
 * responsables; los datos del profesional salen del sello de firma.
 *
 * A VALIDAR con el cliente (decision 42): que campos son obligatorios para firmar, y la lista de "origen"
 * (se usan las 15 causas externas de RIPS, que coinciden en numero con las 15 opciones de F1).
 * Idempotente: si el formato existe no se toca; los cambios se hacen creando una version nueva desde la API.
 */
class FormatosSeeder extends Seeder
{
    public const CODIGO_HC_INGRESO = 'HC_INGRESO';

    private const ORIGENES = [
        'Accidente de trabajo', 'Accidente de tránsito', 'Accidente rábico', 'Accidente ofídico',
        'Otro tipo de accidente', 'Evento catastrófico', 'Lesión por agresión', 'Lesión autoinfligida',
        'Sospecha de maltrato físico', 'Sospecha de abuso sexual', 'Sospecha de violencia sexual',
        'Sospecha de maltrato emocional', 'Enfermedad general', 'Enfermedad profesional', 'Otra',
    ];

    public function run(): void
    {
        $formato = Formato::firstOrCreate(['codigo' => self::CODIGO_HC_INGRESO], [
            'nombre' => 'Historia clínica de ingreso',
            'tipo_documento' => 'ingreso_clinico',
            'servicio' => null,
            'activo' => true,
        ]);

        if ($formato->versiones()->exists()) {
            return;
        }

        $largo = fn (string $clave, string $etiqueta, bool $req = false) => ['clave' => $clave, 'etiqueta' => $etiqueta, 'tipo' => 'texto_largo', 'requerido' => $req];

        FormatoVersion::create([
            'formato_id' => $formato->id,
            'version' => 1,
            'estado' => FormatoVersion::PUBLICADA,
            'publicada_at' => now(),
            'esquema' => ['secciones' => [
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
            ]],
        ]);
    }
}
