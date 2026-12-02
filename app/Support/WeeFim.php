<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Escala WeeFIM (HC-07): 18 items puntuados de 1 a 7 en 3 dominios (autocuidado, movilidad, cognicion).
 * Regla de F1: DOM MOTOR = autocuidado + movilidad, DOM COGN = cognicion, total = suma (maximo 126),
 * porcentaje = total / 126 * 100. El calculo se hace SOLO en el servidor.
 * Los nombres de los items son los del instrumento WeeFIM; A VALIDAR contra la hoja de F1 (decision 44).
 */
final class WeeFim
{
    public const MINIMO = 1;

    public const MAXIMO = 7;

    /** codigo => [dominio, etiqueta] (18 items) */
    public const ITEMS = [
        'alimentacion' => ['autocuidado', 'Alimentación'],
        'arreglo_personal' => ['autocuidado', 'Arreglo personal'],
        'bano' => ['autocuidado', 'Baño'],
        'vestido_superior' => ['autocuidado', 'Vestido parte superior'],
        'vestido_inferior' => ['autocuidado', 'Vestido parte inferior'],
        'aseo_perineal' => ['autocuidado', 'Aseo perineal / uso del sanitario'],
        'control_vesical' => ['autocuidado', 'Control vesical'],
        'control_intestinal' => ['autocuidado', 'Control intestinal'],
        'transferencia_silla' => ['movilidad', 'Transferencia cama / silla / silla de ruedas'],
        'transferencia_sanitario' => ['movilidad', 'Transferencia al sanitario'],
        'transferencia_ducha' => ['movilidad', 'Transferencia a bañera / ducha'],
        'locomocion' => ['movilidad', 'Locomoción (marcha / silla de ruedas / gateo)'],
        'escaleras' => ['movilidad', 'Escaleras'],
        'comprension' => ['cognicion', 'Comprensión'],
        'expresion' => ['cognicion', 'Expresión'],
        'interaccion_social' => ['cognicion', 'Interacción social'],
        'resolucion_problemas' => ['cognicion', 'Resolución de problemas'],
        'memoria' => ['cognicion', 'Memoria'],
    ];

    public const DOMINIOS = ['autocuidado' => 'Autocuidado', 'movilidad' => 'Movilidad', 'cognicion' => 'Cognición'];

    public static function maximoTotal(): int
    {
        return count(self::ITEMS) * self::MAXIMO; // 126
    }

    /**
     * @param  array<string, int>  $puntajes  los 18 items, ya validados
     * @return array{subtotales: array<string, int>, dom_motor: int, dom_cogn: int, total: int, maximo: int, porcentaje: float}
     */
    public static function calcular(array $puntajes): array
    {
        $subtotales = array_fill_keys(array_keys(self::DOMINIOS), 0);
        foreach (self::ITEMS as $codigo => [$dominio]) {
            $subtotales[$dominio] += (int) $puntajes[$codigo];
        }
        $total = array_sum($subtotales);

        return [
            'subtotales' => $subtotales,
            'dom_motor' => $subtotales['autocuidado'] + $subtotales['movilidad'],
            'dom_cogn' => $subtotales['cognicion'],
            'total' => $total,
            'maximo' => self::maximoTotal(),
            'porcentaje' => round($total / self::maximoTotal() * 100, 2),
        ];
    }

    /** @return array<string, list<string>> errores por item */
    public static function validar(mixed $puntajes): array
    {
        if (! is_array($puntajes)) {
            return ['puntajes' => ['Envie los 18 items.']];
        }
        $errores = [];
        foreach (array_diff_key($puntajes, self::ITEMS) as $codigo => $_) {
            $errores["puntajes.{$codigo}"][] = 'Item no pertenece a la escala.';
        }
        foreach (self::ITEMS as $codigo => [, $etiqueta]) {
            $v = $puntajes[$codigo] ?? null;
            if (! is_int($v) || $v < self::MINIMO || $v > self::MAXIMO) {
                $errores["puntajes.{$codigo}"][] = "{$etiqueta}: puntaje entero de 1 a 7.";
            }
        }

        return $errores;
    }

    /** Definicion para el formulario. */
    public static function definicion(): array
    {
        return [
            'tipo' => 'weefim',
            'minimo' => self::MINIMO,
            'maximo' => self::MAXIMO,
            'maximo_total' => self::maximoTotal(),
            'dominios' => collect(self::DOMINIOS)->map(fn ($nombre, $clave) => [
                'clave' => $clave,
                'nombre' => $nombre,
                'items' => collect(self::ITEMS)->filter(fn ($i) => $i[0] === $clave)->map(fn ($i, $c) => ['codigo' => $c, 'etiqueta' => $i[1]])->values(),
            ])->values(),
        ];
    }
}
