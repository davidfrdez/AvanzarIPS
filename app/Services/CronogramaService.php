<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Models\Autorizacion;
use App\Models\Cronograma;
use App\Models\Episodio;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\Parametros;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cronograma mensual y sesiones de rehabilitacion (AGE-01/02).
 * - Un cronograma por episodio y mes. Se arma con dias de la semana (L-V), hora de inicio y sesiones por dia;
 *   las sesiones duran el parametro `agenda.duracion_sesion_min` y se encadenan.
 * - Solo se generan sesiones desde hoy: el pasado no se programa.
 * - Nada se borra: regenerar cancela las sesiones futuras aun programadas y crea las nuevas; una sesion se cancela
 *   o se reprograma (la nueva guarda la referencia a la original).
 * - Horas: provisionalmente 1 sesion = 1 hora autorizada (N5 sin confirmar). Se informa si se excede lo autorizado.
 * - Los festivos no se descuentan solos (no hay calendario de festivos): se cancelan a mano.
 */
final class CronogramaService
{
    private const DIAS_ISO = ['L' => 1, 'M' => 2, 'X' => 3, 'J' => 4, 'V' => 5];

    /** @param  array{episodio_id: int, anio: int, mes: int, dias: list<string>, hora_inicio: string, sesiones_por_dia: int, observaciones?: ?string}  $datos */
    public function crear(Paciente $paciente, User $usuario, array $datos): Cronograma
    {
        $episodio = $this->episodioDeRehabilitacion($paciente, (int) $datos['episodio_id']);
        $this->exigirMesNoPasado((int) $datos['anio'], (int) $datos['mes']);
        $this->exigirHorario($datos['hora_inicio'], (int) $datos['sesiones_por_dia']);

        return DB::transaction(function () use ($paciente, $usuario, $datos, $episodio): Cronograma {
            if (Cronograma::where('episodio_id', $episodio->id)->where('anio', $datos['anio'])->where('mes', $datos['mes'])->lockForUpdate()->exists()) {
                throw new ReglaNegocioException('El episodio ya tiene cronograma para ese mes. Ajustelo o regenerelo.', 409);
            }

            $cronograma = Cronograma::create([
                'paciente_id' => $paciente->id,
                'episodio_id' => $episodio->id,
                'anio' => (int) $datos['anio'],
                'mes' => (int) $datos['mes'],
                'dias' => array_values($datos['dias']),
                'hora_inicio' => $this->hora($datos['hora_inicio']),
                'sesiones_por_dia' => (int) $datos['sesiones_por_dia'],
                'observaciones' => $datos['observaciones'] ?? null,
                'created_by' => $usuario->id,
            ]);
            $creadas = $this->generar($cronograma, $paciente, $usuario);
            Auditoria::registrar(AccionAuditoria::CREAR, 'sesiones', $cronograma->id, ['generadas' => $creadas], $paciente->id);

            return $cronograma;
        });
    }

    /** Cambia dias, hora o sesiones por dia: cancela las sesiones futuras aun programadas y genera las nuevas. */
    public function regenerar(Cronograma $cronograma, User $usuario, array $datos): Cronograma
    {
        $this->exigirMesNoPasado($cronograma->anio, $cronograma->mes);
        $this->exigirHorario($datos['hora_inicio'] ?? $cronograma->hora_inicio, (int) ($datos['sesiones_por_dia'] ?? $cronograma->sesiones_por_dia));
        if (! $cronograma->episodio->estaAbierto()) {
            throw new ReglaNegocioException('El episodio esta cerrado.');
        }

        return DB::transaction(function () use ($cronograma, $usuario, $datos): Cronograma {
            $hoy = CarbonImmutable::today();
            $enCurso = $cronograma->sesiones()->whereDate('fecha', $hoy)->whereIn('estado', [Sesion::PRESENTE, Sesion::EN_CURSO])->exists();
            if ($enCurso) {
                throw new ReglaNegocioException('Hay sesiones de hoy en atencion. Regenere el cronograma cuando terminen.');
            }

            $canceladas = 0;
            foreach ($cronograma->sesiones()->where('estado', Sesion::PROGRAMADA)->whereDate('fecha', '>=', $hoy)->get() as $s) {
                $s->update(['estado' => Sesion::CANCELADA, 'motivo' => 'Cronograma regenerado']);
                $canceladas++;
            }

            $cambios = array_intersect_key($datos, array_flip(['dias', 'hora_inicio', 'sesiones_por_dia', 'observaciones']));
            if (isset($cambios['hora_inicio'])) {
                $cambios['hora_inicio'] = $this->hora($cambios['hora_inicio']);
            }
            $cronograma->update($cambios);

            $creadas = $this->generar($cronograma->refresh(), $cronograma->paciente, $usuario);
            Auditoria::registrar(AccionAuditoria::EDITAR, 'sesiones', $cronograma->id, ['canceladas' => $canceladas, 'generadas' => $creadas], $cronograma->paciente_id);

            return $cronograma;
        });
    }

    public function agregarSesion(Cronograma $cronograma, User $usuario, string $fecha, string $horaInicio): Sesion
    {
        $dia = $this->exigirFechaDelCronograma($cronograma, $fecha);
        if (! $cronograma->episodio->estaAbierto()) {
            throw new ReglaNegocioException('El episodio esta cerrado.');
        }

        return DB::transaction(function () use ($cronograma, $usuario, $dia, $horaInicio): Sesion {
            [$inicio, $fin] = $this->franja($horaInicio, 0);
            $this->exigirSinCruce($cronograma->paciente_id, $dia, $inicio, $fin);

            return Sesion::create([
                'cronograma_id' => $cronograma->id, 'paciente_id' => $cronograma->paciente_id, 'episodio_id' => $cronograma->episodio_id,
                'sede_id' => $cronograma->paciente->sede_id, 'fecha' => $dia->toDateString(), 'hora_inicio' => $inicio, 'hora_fin' => $fin,
                'estado' => Sesion::PROGRAMADA, 'created_by' => $usuario->id,
            ]);
        });
    }

    public function cancelar(Sesion $sesion, string $motivo): Sesion
    {
        $this->exigirProgramada($sesion);
        $sesion->update(['estado' => Sesion::CANCELADA, 'motivo' => $motivo]);

        return $sesion->refresh();
    }

    /** @return array{0: Sesion, 1: Sesion} [original, nueva] */
    public function reprogramar(Sesion $sesion, User $usuario, string $fecha, string $horaInicio, string $motivo): array
    {
        $this->exigirProgramada($sesion);
        $cronograma = $sesion->cronograma;
        $dia = $this->exigirFechaDelCronograma($cronograma, $fecha);

        return DB::transaction(function () use ($sesion, $usuario, $cronograma, $dia, $horaInicio, $motivo): array {
            [$inicio, $fin] = $this->franja($horaInicio, 0);
            $this->exigirSinCruce($sesion->paciente_id, $dia, $inicio, $fin, $sesion->id);

            $sesion->update(['estado' => Sesion::REPROGRAMADA, 'motivo' => $motivo]);
            $nueva = Sesion::create([
                'cronograma_id' => $cronograma->id, 'paciente_id' => $sesion->paciente_id, 'episodio_id' => $sesion->episodio_id,
                'sede_id' => $sesion->sede_id, 'fecha' => $dia->toDateString(), 'hora_inicio' => $inicio, 'hora_fin' => $fin,
                'estado' => Sesion::PROGRAMADA, 'reprogramada_de_id' => $sesion->id, 'created_by' => $usuario->id,
            ]);

            return [$sesion->refresh(), $nueva];
        });
    }

    /**
     * Carga del mes para varios pacientes, todo o nada (AGE-01).
     *
     * @param  list<array{paciente_id: int, episodio_id: int, dias: list<string>, hora_inicio: string, sesiones_por_dia: int}>  $items
     * @param  callable(Paciente): bool  $enAlcance
     * @return list<Cronograma>
     */
    public function lote(User $usuario, int $anio, int $mes, array $items, callable $enAlcance): array
    {
        $errores = [];
        $pacientes = Paciente::whereKey(array_column($items, 'paciente_id'))->get()->keyBy('id');
        foreach ($items as $i => $item) {
            $p = $pacientes->get($item['paciente_id']);
            if (! $p || ! $enAlcance($p)) {
                $errores["items.{$i}.paciente_id"] = 'Paciente no encontrado.';
            }
        }
        if ($errores) {
            throw ValidationException::withMessages($errores);
        }

        return DB::transaction(function () use ($usuario, $anio, $mes, $items, $pacientes): array {
            $creados = [];
            foreach ($items as $i => $item) {
                try {
                    $creados[] = $this->crear($pacientes[$item['paciente_id']], $usuario, $item + ['anio' => $anio, 'mes' => $mes]);
                } catch (ReglaNegocioException|ValidationException $e) {
                    $mensaje = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
                    throw ValidationException::withMessages(["items.{$i}" => "Fila {$i}: {$mensaje} No se guardo ningun cronograma."]);
                }
            }

            return $creados;
        });
    }

    /** Resumen de horas del cronograma frente a lo autorizado (1 sesion = 1 hora, provisional N5). */
    public function resumen(Cronograma $cronograma): array
    {
        $porEstado = $cronograma->sesiones()->getQuery()->reorder()->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado')
            ->map(fn ($n) => (int) $n)->all();
        $vigentes = array_sum(array_intersect_key($porEstado, array_flip(Sesion::VIGENTES)));

        $inicioMes = CarbonImmutable::create($cronograma->anio, $cronograma->mes, 1);
        $autorizadas = (int) Autorizacion::where('episodio_id', $cronograma->episodio_id)->where('estado', Autorizacion::ACTIVA)
            ->whereDate('vigencia_desde', '<=', $inicioMes->endOfMonth())->whereDate('vigencia_hasta', '>=', $inicioMes)
            ->sum('horas_autorizadas');

        return [
            'sesiones_por_estado' => $porEstado,
            'sesiones_vigentes' => $vigentes,
            'horas_autorizadas_mes' => $autorizadas,
            'excede_autorizacion' => $vigentes > $autorizadas,
            'regla_horas' => '1 sesion = 1 hora autorizada (provisional, N5)',
        ];
    }

    private function generar(Cronograma $cronograma, Paciente $paciente, User $usuario): int
    {
        $hoy = CarbonImmutable::today();
        $dia = CarbonImmutable::create($cronograma->anio, $cronograma->mes, 1);
        $fin = $dia->endOfMonth();
        $isos = array_map(fn ($d) => self::DIAS_ISO[$d], $cronograma->dias);
        $ahora = now();
        $filas = [];

        for (; $dia->lessThanOrEqualTo($fin); $dia = $dia->addDay()) {
            if ($dia->lessThan($hoy) || ! in_array($dia->dayOfWeekIso, $isos, true)) {
                continue;
            }
            for ($n = 0; $n < $cronograma->sesiones_por_dia; $n++) {
                [$inicio, $finSesion] = $this->franja($cronograma->hora_inicio, $n);
                if ($this->hayCruce($paciente->id, $dia, $inicio, $finSesion)) {
                    continue; // ya existe una sesion vigente del paciente en esa franja (p. ej. agregada a mano)
                }
                $filas[] = [
                    'cronograma_id' => $cronograma->id, 'paciente_id' => $paciente->id, 'episodio_id' => $cronograma->episodio_id,
                    'sede_id' => $paciente->sede_id, 'fecha' => $dia->toDateString(), 'hora_inicio' => $inicio, 'hora_fin' => $finSesion,
                    'estado' => Sesion::PROGRAMADA, 'created_by' => $usuario->id, 'created_at' => $ahora, 'updated_at' => $ahora,
                ];
            }
        }
        // Insercion directa: la auditoria queda como un evento por cronograma con el numero de sesiones.
        foreach (array_chunk($filas, 200) as $lote) {
            Sesion::insert($lote);
        }

        return count($filas);
    }

    /** @return array{0: string, 1: string} hora de inicio y fin (H:i:s) de la sesion n del dia */
    private function franja(string $horaInicio, int $n): array
    {
        $duracion = Parametros::int('agenda.duracion_sesion_min');
        $inicio = CarbonImmutable::createFromFormat('H:i:s', $this->hora($horaInicio))->addMinutes($duracion * $n);

        return [$inicio->format('H:i:s'), $inicio->addMinutes($duracion)->format('H:i:s')];
    }

    private function hora(string $hora): string
    {
        return strlen($hora) === 5 ? "{$hora}:00" : $hora;
    }

    private function exigirHorario(string $horaInicio, int $sesionesPorDia): void
    {
        $duracion = Parametros::int('agenda.duracion_sesion_min');
        $inicio = CarbonImmutable::createFromFormat('H:i:s', $this->hora($horaInicio));
        if ($inicio->copy()->addMinutes($duracion * $sesionesPorDia)->format('Y-m-d') !== $inicio->format('Y-m-d')) {
            throw ValidationException::withMessages(['sesiones_por_dia' => 'Las sesiones del dia pasan de medianoche.']);
        }
    }

    private function exigirMesNoPasado(int $anio, int $mes): void
    {
        if (CarbonImmutable::create($anio, $mes, 1)->endOfMonth()->lessThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['mes' => 'No se programa un mes que ya paso.']);
        }
    }

    private function exigirFechaDelCronograma(Cronograma $cronograma, string $fecha): CarbonImmutable
    {
        $dia = CarbonImmutable::parse($fecha)->startOfDay();
        if ($dia->year !== $cronograma->anio || $dia->month !== $cronograma->mes) {
            throw ValidationException::withMessages(['fecha' => 'La fecha debe ser del mes del cronograma. Para otro mes use su cronograma.']);
        }
        if ($dia->lessThan(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['fecha' => 'No se programa una fecha pasada.']);
        }

        return $dia;
    }

    private function exigirProgramada(Sesion $sesion): void
    {
        if ($sesion->estado !== Sesion::PROGRAMADA) {
            throw new ReglaNegocioException('Solo una sesion programada se cancela o reprograma.');
        }
    }

    private function exigirSinCruce(int $pacienteId, CarbonImmutable $dia, string $inicio, string $fin, ?int $excepto = null): void
    {
        if ($this->hayCruce($pacienteId, $dia, $inicio, $fin, $excepto)) {
            throw ValidationException::withMessages(['hora_inicio' => 'El paciente ya tiene una sesion en ese horario.']);
        }
    }

    private function hayCruce(int $pacienteId, CarbonImmutable $dia, string $inicio, string $fin, ?int $excepto = null): bool
    {
        return Sesion::where('paciente_id', $pacienteId)->whereDate('fecha', $dia)->whereIn('estado', Sesion::VIGENTES)
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto))
            ->where('hora_inicio', '<', $fin)->where('hora_fin', '>', $inicio)->exists();
    }

    private function episodioDeRehabilitacion(Paciente $paciente, int $episodioId): Episodio
    {
        $episodio = Episodio::whereKey($episodioId)->where('paciente_id', $paciente->id)->first()
            ?? throw new ReglaNegocioException('El episodio no pertenece al paciente.');
        if ($episodio->servicio !== Episodio::SERVICIO_REHABILITACION || ! $episodio->estaAbierto()) {
            throw new ReglaNegocioException('El cronograma requiere un episodio abierto de rehabilitacion.');
        }

        return $episodio;
    }
}
