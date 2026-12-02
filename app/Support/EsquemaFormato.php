<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Cie10;

/**
 * Esquema JSON de un formato clinico (HC-11) y validacion del contenido contra el esquema.
 *
 * Esquema: {"secciones": [{"clave", "titulo", "campos": [{"clave", "etiqueta", "tipo", "requerido"?, "opciones"?}]}]}
 * Tipos: texto (<=500), texto_largo (<=10000), numero, fecha, si_no, opcion, opciones_multiples, cie10 (id activo).
 * Contenido: {"<clave_seccion>": {"<clave_campo>": valor}}. Las claves desconocidas se rechazan.
 * Los campos `requerido` solo se exigen al firmar: un borrador puede guardarse incompleto.
 */
final class EsquemaFormato
{
    public const TIPOS = ['texto', 'texto_largo', 'numero', 'fecha', 'si_no', 'opcion', 'opciones_multiples', 'cie10'];

    private const CLAVE = '/^[a-z][a-z0-9_]{0,59}$/';

    /** @return list<string> errores de estructura (vacio = valido) */
    public static function validarEsquema(mixed $esquema): array
    {
        $errores = [];
        $secciones = is_array($esquema) ? ($esquema['secciones'] ?? null) : null;
        if (! is_array($secciones) || $secciones === []) {
            return ['El esquema debe tener al menos una seccion en "secciones".'];
        }

        $clavesSeccion = [];
        foreach ($secciones as $i => $s) {
            $clave = is_array($s) ? ($s['clave'] ?? null) : null;
            if (! is_string($clave) || ! preg_match(self::CLAVE, $clave)) {
                $errores[] = "Seccion {$i}: clave invalida (minusculas, numeros y guion bajo).";

                continue;
            }
            if (in_array($clave, $clavesSeccion, true)) {
                $errores[] = "Seccion {$clave}: clave repetida.";
            }
            $clavesSeccion[] = $clave;
            if (! is_string($s['titulo'] ?? null) || trim($s['titulo']) === '') {
                $errores[] = "Seccion {$clave}: falta el titulo.";
            }

            $campos = $s['campos'] ?? null;
            if (! is_array($campos) || $campos === []) {
                $errores[] = "Seccion {$clave}: debe tener campos.";

                continue;
            }
            $clavesCampo = [];
            foreach ($campos as $j => $c) {
                $cc = is_array($c) ? ($c['clave'] ?? null) : null;
                if (! is_string($cc) || ! preg_match(self::CLAVE, $cc)) {
                    $errores[] = "Seccion {$clave}, campo {$j}: clave invalida.";

                    continue;
                }
                if (in_array($cc, $clavesCampo, true)) {
                    $errores[] = "Campo {$clave}.{$cc}: clave repetida.";
                }
                $clavesCampo[] = $cc;
                if (! is_string($c['etiqueta'] ?? null) || trim($c['etiqueta']) === '') {
                    $errores[] = "Campo {$clave}.{$cc}: falta la etiqueta.";
                }
                if (! in_array($c['tipo'] ?? null, self::TIPOS, true)) {
                    $errores[] = "Campo {$clave}.{$cc}: tipo no soportado.";
                }
                if (in_array($c['tipo'] ?? null, ['opcion', 'opciones_multiples'], true)) {
                    $op = $c['opciones'] ?? null;
                    if (! is_array($op) || $op === [] || count($op) !== count(array_unique($op)) || array_filter($op, fn ($o) => ! is_string($o) || $o === '') !== []) {
                        $errores[] = "Campo {$clave}.{$cc}: las opciones deben ser textos unicos y no vacios.";
                    }
                }
            }
        }

        return $errores;
    }

    /**
     * @param  array<string, mixed>  $contenido
     * @return array<string, list<string>> errores por "seccion.campo"
     */
    public static function validarContenido(array $esquema, array $contenido, bool $completo): array
    {
        $errores = [];
        $definidas = [];

        foreach ($esquema['secciones'] as $s) {
            $definidas[$s['clave']] = array_column($s['campos'], null, 'clave');
        }

        foreach ($contenido as $seccion => $valores) {
            if (! isset($definidas[$seccion])) {
                $errores[(string) $seccion][] = 'Seccion no definida en el formato.';

                continue;
            }
            if (! is_array($valores)) {
                $errores[(string) $seccion][] = 'La seccion debe ser un objeto.';

                continue;
            }
            foreach ($valores as $campo => $valor) {
                if (! isset($definidas[$seccion][$campo])) {
                    $errores["{$seccion}.{$campo}"][] = 'Campo no definido en el formato.';

                    continue;
                }
                if ($valor === null || $valor === '' || $valor === []) {
                    continue;
                }
                if ($error = self::errorDeTipo($definidas[$seccion][$campo], $valor)) {
                    $errores["{$seccion}.{$campo}"][] = $error;
                }
            }
        }

        if ($completo) {
            foreach ($definidas as $seccion => $campos) {
                foreach ($campos as $campo => $def) {
                    $valor = $contenido[$seccion][$campo] ?? null;
                    if (! empty($def['requerido']) && ($valor === null || $valor === '' || $valor === [])) {
                        $errores["{$seccion}.{$campo}"][] = 'Campo obligatorio para firmar: '.$def['etiqueta'].'.';
                    }
                }
            }
        }

        return $errores;
    }

    private static function errorDeTipo(array $def, mixed $valor): ?string
    {
        return match ($def['tipo']) {
            'texto' => is_string($valor) && mb_strlen($valor) <= 500 ? null : 'Texto de hasta 500 caracteres.',
            'texto_largo' => is_string($valor) && mb_strlen($valor) <= 10000 ? null : 'Texto de hasta 10000 caracteres.',
            'numero' => is_int($valor) || is_float($valor) ? null : 'Debe ser un numero.',
            'fecha' => is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) && strtotime($valor) !== false ? null : 'Fecha AAAA-MM-DD.',
            'si_no' => is_bool($valor) ? null : 'Debe ser verdadero o falso.',
            'opcion' => is_string($valor) && in_array($valor, $def['opciones'], true) ? null : 'Opcion no valida.',
            'opciones_multiples' => is_array($valor) && array_diff($valor, $def['opciones']) === [] && count($valor) === count(array_unique($valor)) ? null : 'Opciones no validas.',
            'cie10' => is_int($valor) && Cie10::whereKey($valor)->where('activo', true)->exists() ? null : 'Diagnostico CIE-10 no valido.',
            default => 'Tipo no soportado.',
        };
    }
}
