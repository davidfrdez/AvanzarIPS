<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Hash de integridad de lo firmado (HC, escalas, programas, evoluciones).
 *
 * Etapa 6 (D16): MySQL guarda las columnas JSON reordenando las claves de los objetos, asi que el arreglo que se
 * lee de la base no conserva el orden con que se firmo y `json_encode` cambia. La forma canonica ordena las claves
 * de los arreglos asociativos (recursivamente) y respeta el orden de las listas, de modo que el hash no depende
 * del motor de base de datos.
 *
 * Compatibilidad: los registros firmados antes de este cambio tienen el hash "legado" (orden de insercion). La
 * verificacion acepta cualquiera de las dos formas; las firmas nuevas usan siempre la canonica.
 */
final class HashFirma
{
    public static function de(array $partes): string
    {
        return self::sha(self::canonico($partes));
    }

    public static function coincide(?string $guardado, array $partes): bool
    {
        if ($guardado === null || $guardado === '') {
            return false;
        }

        return hash_equals($guardado, self::de($partes)) || hash_equals($guardado, self::sha($partes));
    }

    private static function canonico(mixed $valor): mixed
    {
        if (! is_array($valor)) {
            return $valor;
        }
        $valor = array_map(self::canonico(...), $valor);
        if (! array_is_list($valor)) {
            ksort($valor, SORT_STRING);
        }

        return $valor;
    }

    private static function sha(array $partes): string
    {
        return hash('sha256', (string) json_encode($partes, JSON_UNESCAPED_UNICODE));
    }
}
