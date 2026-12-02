<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Parametro;
use App\Models\ParametroHistorial;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

/**
 * Lectura/escritura de parametros editables. Precedencia: tabla `parametros` > config (entorno) > defecto.
 */
final class Parametros
{
    private const CACHE_KEY = 'parametros.todos';

    public static function int(string $clave): int
    {
        $def = CatalogoParametros::DEFINICION[$clave] ?? throw new InvalidArgumentException("Parametro desconocido: {$clave}");
        $valor = self::todos()[$clave] ?? config($clave) ?? $def['defecto'];

        return (int) $valor;
    }

    /** @return array<string, string> valores guardados en BD */
    public static function todos(): array
    {
        return Cache::remember(self::CACHE_KEY, 60, fn () => Parametro::query()->pluck('valor', 'clave')->all());
    }

    /** Valida tipo y rango, guarda y registra el historial. */
    public static function establecer(string $clave, int $valor, ?int $usuarioId): void
    {
        $def = CatalogoParametros::DEFINICION[$clave] ?? throw new InvalidArgumentException("Parametro desconocido: {$clave}");

        if ($valor < $def['min'] || $valor > $def['max']) {
            throw new InvalidArgumentException("El valor de {$clave} debe estar entre {$def['min']} y {$def['max']}.");
        }

        $anterior = Parametro::where('clave', $clave)->value('valor');
        if ($anterior !== null && (int) $anterior === $valor) {
            return;
        }

        Parametro::updateOrCreate(['clave' => $clave], ['valor' => (string) $valor]);
        ParametroHistorial::create([
            'clave' => $clave,
            'valor_anterior' => $anterior,
            'valor_nuevo' => (string) $valor,
            'usuario_id' => $usuarioId,
            'created_at' => now(),
        ]);

        Cache::forget(self::CACHE_KEY);
    }
}
