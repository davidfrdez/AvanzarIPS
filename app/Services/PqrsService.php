<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ReglaNegocioException;
use App\Models\Pqrs;
use App\Models\User;
use App\Support\Parametros;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * PQRS del portal (Etapa 5, E3 — decision 69): radicado consecutivo por año, vencimiento en dias habiles
 * (lunes a viernes; los festivos aun no se descuentan, A13) y flujo recibida -> en_tramite -> respondida -> cerrada.
 * El plazo es un parametro A VALIDAR juridicamente: no se afirma cumplimiento normativo.
 */
final class PqrsService
{
    /** @param  array{tipo: string, asunto: string, descripcion: string}  $datos */
    public function radicar(User $usuario, int $pacienteId, array $datos): Pqrs
    {
        return DB::transaction(function () use ($usuario, $pacienteId, $datos): Pqrs {
            $anio = now()->format('Y');
            $prefijo = "PQRS-{$anio}-";
            $ultimo = Pqrs::where('radicado', 'like', "{$prefijo}%")->lockForUpdate()->orderByDesc('radicado')->value('radicado');
            $consecutivo = $ultimo ? ((int) substr($ultimo, strlen($prefijo))) + 1 : 1;

            return Pqrs::create([
                'radicado' => $prefijo.str_pad((string) $consecutivo, 6, '0', STR_PAD_LEFT),
                'tipo' => $datos['tipo'], 'paciente_id' => $pacienteId, 'usuario_id' => $usuario->id,
                'asunto' => $datos['asunto'], 'descripcion' => $datos['descripcion'], 'estado' => Pqrs::RECIBIDA,
                'vence_el' => self::sumarDiasHabiles(CarbonImmutable::today(), Parametros::int('pqrs.dias_habiles_respuesta'))->toDateString(),
            ]);
        });
    }

    public function tramitar(Pqrs $pqrs, User $actor, ?string $nota): Pqrs
    {
        if ($pqrs->estado !== Pqrs::RECIBIDA) {
            throw new ReglaNegocioException('Solo se pone en trámite una PQRS recibida.');
        }
        $pqrs->update(['estado' => Pqrs::EN_TRAMITE, 'tramitada_por' => $actor->id, 'tramitada_at' => now(), 'nota_tramite' => $nota]);

        return $pqrs->refresh();
    }

    public function responder(Pqrs $pqrs, User $actor, string $respuesta): Pqrs
    {
        if (! in_array($pqrs->estado, Pqrs::ABIERTAS, true)) {
            throw new ReglaNegocioException('La PQRS ya fue respondida.');
        }
        $pqrs->update(['estado' => Pqrs::RESPONDIDA, 'respuesta' => $respuesta, 'respondida_por' => $actor->id, 'respondida_at' => now()]);

        return $pqrs->refresh();
    }

    public function cerrar(Pqrs $pqrs, User $actor): Pqrs
    {
        if ($pqrs->estado !== Pqrs::RESPONDIDA) {
            throw new ReglaNegocioException('Solo se cierra una PQRS respondida.');
        }
        $pqrs->update(['estado' => Pqrs::CERRADA, 'cerrada_por' => $actor->id, 'cerrada_at' => now()]);

        return $pqrs->refresh();
    }

    /** Suma dias habiles de lunes a viernes (sin festivos: A13 pendiente). */
    public static function sumarDiasHabiles(CarbonImmutable $desde, int $dias): CarbonImmutable
    {
        $fecha = $desde;
        while ($dias > 0) {
            $fecha = $fecha->addDay();
            if (! $fecha->isWeekend()) {
                $dias--;
            }
        }

        return $fecha;
    }
}
