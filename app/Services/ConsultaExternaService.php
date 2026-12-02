<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ReglaNegocioException;
use App\Models\CitaConsulta;
use App\Models\ControlConsulta;
use App\Models\Episodio;
use App\Models\HcDocumento;
use App\Models\OrdenPrograma;
use App\Models\Paciente;
use App\Models\User;
use App\Support\Parametros;
use Carbon\CarbonImmutable;
use Database\Seeders\FormatosSeeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Consulta externa (4c.1–4c.3): citas por especialista con estados, la consulta como documento de la HC
 * (formato CONSULTA_EXTERNA, sin campos hasta N1), el control sugerido y la orden de remision a rehabilitacion.
 * - Una cita en estado final no cambia; reprogramar deja la original enlazada.
 * - El especialista no tiene dos citas que se crucen; el paciente tampoco.
 * - La consulta la escribe y firma el especialista de la cita, el dia de la cita. Al firmarla la cita queda atendida.
 */
final class ConsultaExternaService
{
    public const PERMISO_ESPECIALISTA = 'ordenes_programa.registrar';

    public function __construct(
        private readonly HistoriaClinicaService $hc,
        private readonly IngresoService $ingresos,
    ) {
    }

    /** Especialistas activos de una sede: quienes ordenan programa y firman en la HC. */
    public function especialistasDeSede(int $sedeId): Collection
    {
        return User::where('esta_activo', true)
            ->whereHas('rol.permisos', fn ($q) => $q->where('vista', self::PERMISO_ESPECIALISTA))
            ->whereHas('rol.permisos', fn ($q) => $q->where('vista', 'hc.firmar'))
            ->whereHas('sedes', fn ($q) => $q->where('sedes.id', $sedeId))
            ->with('especialidad:id,nombre')
            ->orderBy('nombre')->get(['id', 'nombre', 'profesion', 'especialidad_id']);
    }

    /** @param array{especialista_id: int, fecha: string, hora_inicio: string, motivo?: ?string, control_id?: ?int} $datos */
    public function programar(Paciente $paciente, User $usuario, array $datos): CitaConsulta
    {
        $episodio = $this->episodioAbierto($paciente);
        $especialista = $this->especialista($paciente, (int) $datos['especialista_id']);
        [$inicio, $fin] = $this->franja($datos['fecha'], $datos['hora_inicio']);

        return DB::transaction(function () use ($paciente, $usuario, $datos, $episodio, $especialista, $inicio, $fin): CitaConsulta {
            $control = null;
            if (! empty($datos['control_id'])) {
                $control = ControlConsulta::whereKey($datos['control_id'])->where('paciente_id', $paciente->id)->lockForUpdate()->first()
                    ?? throw ValidationException::withMessages(['control_id' => 'El control no es de este paciente.']);
                if ($control->estado !== ControlConsulta::PENDIENTE) {
                    throw new ReglaNegocioException('El control ya fue '.$control->estado.'.', 409);
                }
            }
            $this->exigirSinCruce($paciente->id, $especialista->id, $inicio, $fin);

            $cita = CitaConsulta::create([
                'paciente_id' => $paciente->id, 'episodio_id' => $episodio->id, 'sede_id' => $paciente->sede_id,
                'especialista_id' => $especialista->id, 'especialidad_id' => $especialista->especialidad_id,
                'fecha' => $inicio->toDateString(), 'hora_inicio' => $inicio->format('H:i:s'), 'hora_fin' => $fin->format('H:i:s'),
                'motivo' => $datos['motivo'] ?? null, 'estado' => CitaConsulta::PROGRAMADA, 'created_by' => $usuario->id,
            ]);
            $control?->update(['estado' => ControlConsulta::AGENDADO, 'cita_agendada_id' => $cita->id]);

            return $cita;
        });
    }

    public function confirmar(CitaConsulta $cita): CitaConsulta
    {
        $this->exigirEstado($cita, [CitaConsulta::PROGRAMADA]);
        $cita->update(['estado' => CitaConsulta::CONFIRMADA, 'confirmada_at' => now()]);

        return $cita->refresh();
    }

    public function cancelar(CitaConsulta $cita, string $motivo): CitaConsulta
    {
        $this->exigirAbiertaSinConsulta($cita);
        $cita->update(['estado' => CitaConsulta::CANCELADA, 'motivo_estado' => $motivo]);

        return $cita->refresh();
    }

    public function noAsistio(CitaConsulta $cita, ?string $motivo): CitaConsulta
    {
        $this->exigirAbiertaSinConsulta($cita);
        if ($cita->fecha->isFuture()) {
            throw new ReglaNegocioException('La inasistencia se registra el dia de la cita o despues.');
        }
        $cita->update(['estado' => CitaConsulta::NO_ASISTIO, 'motivo_estado' => $motivo]);

        return $cita->refresh();
    }

    /** @return array{0: CitaConsulta, 1: CitaConsulta} [original, nueva] */
    public function reprogramar(CitaConsulta $cita, User $usuario, string $fecha, string $hora, string $motivo, ?int $especialistaId = null): array
    {
        $this->exigirAbiertaSinConsulta($cita);
        $paciente = $cita->paciente;
        $especialista = $this->especialista($paciente, $especialistaId ?? $cita->especialista_id);
        [$inicio, $fin] = $this->franja($fecha, $hora);

        return DB::transaction(function () use ($cita, $usuario, $especialista, $inicio, $fin, $motivo): array {
            $this->exigirSinCruce($cita->paciente_id, $especialista->id, $inicio, $fin, $cita->id);
            $cita->update(['estado' => CitaConsulta::REPROGRAMADA, 'motivo_estado' => $motivo]);
            $nueva = CitaConsulta::create([
                'paciente_id' => $cita->paciente_id, 'episodio_id' => $cita->episodio_id, 'sede_id' => $cita->sede_id,
                'especialista_id' => $especialista->id, 'especialidad_id' => $especialista->especialidad_id,
                'fecha' => $inicio->toDateString(), 'hora_inicio' => $inicio->format('H:i:s'), 'hora_fin' => $fin->format('H:i:s'),
                'motivo' => $cita->motivo, 'estado' => CitaConsulta::PROGRAMADA, 'reprogramada_de_id' => $cita->id,
                'created_by' => $usuario->id,
            ]);
            // Un control agendado en la cita original pasa a la nueva.
            ControlConsulta::where('cita_agendada_id', $cita->id)->update(['cita_agendada_id' => $nueva->id]);

            return [$cita->refresh(), $nueva];
        });
    }

    /** Abre el borrador de la consulta en la HC. Solo el especialista de la cita y el dia de la cita. */
    public function iniciarConsulta(CitaConsulta $cita, User $especialista): HcDocumento
    {
        if ($cita->especialista_id !== $especialista->id) {
            throw new ReglaNegocioException('Solo el especialista de la cita registra la consulta.', 403);
        }
        $this->exigirEstado($cita, CitaConsulta::ABIERTAS);
        if (! $cita->fecha->isToday()) {
            throw new ReglaNegocioException('La consulta se registra el dia de la cita.');
        }

        return DB::transaction(function () use ($cita, $especialista): HcDocumento {
            $cita = CitaConsulta::whereKey($cita->id)->lockForUpdate()->firstOrFail();
            if ($cita->hc_documento_id !== null) {
                throw new ReglaNegocioException('La cita ya tiene una consulta. Continue el borrador existente.', 409);
            }
            $documento = $this->hc->crearDocumento(
                $cita->paciente, $especialista, FormatosSeeder::CODIGO_CONSULTA_EXTERNA, $cita->episodio_id, [], desdeCita: true,
            );
            $cita->update(['hc_documento_id' => $documento->id]);

            return $documento;
        });
    }

    /** Llamado al firmar la consulta en la HC (sin dependencia circular): la cita queda atendida. */
    public static function consultaFirmada(HcDocumento $documento): void
    {
        $cita = CitaConsulta::where('hc_documento_id', $documento->id)->first();
        if ($cita && in_array($cita->estado, CitaConsulta::ABIERTAS, true)) {
            $cita->update(['estado' => CitaConsulta::ATENDIDA]);
        }
    }

    public function sugerirControl(CitaConsulta $cita, User $especialista, ?string $fecha, ?string $nota): ControlConsulta
    {
        $this->exigirConsultaFirmadaPropia($cita, $especialista);
        if ($cita->control()->exists()) {
            throw new ReglaNegocioException('La consulta ya tiene un control sugerido.', 409);
        }
        $sugerida = $fecha !== null
            ? CarbonImmutable::parse($fecha)
            : CarbonImmutable::parse($cita->fecha->toDateString())->addMonthsNoOverflow(Parametros::int('consulta.meses_control_sugerido'));
        if ($sugerida->lte($cita->fecha)) {
            throw ValidationException::withMessages(['fecha_sugerida' => 'El control debe ser posterior a la consulta.']);
        }

        return ControlConsulta::create([
            'paciente_id' => $cita->paciente_id, 'episodio_id' => $cita->episodio_id, 'cita_origen_id' => $cita->id,
            'especialista_id' => $especialista->id, 'fecha_sugerida' => $sugerida->toDateString(), 'nota' => $nota,
            'estado' => ControlConsulta::PENDIENTE, 'created_by' => $especialista->id,
        ]);
    }

    public function descartarControl(ControlConsulta $control, string $motivo): ControlConsulta
    {
        $control->update(['estado' => ControlConsulta::DESCARTADO, 'motivo_descarte' => $motivo]);

        return $control->refresh();
    }

    public function ordenarPrograma(CitaConsulta $cita, User $especialista, int $horas, ?string $observaciones): OrdenPrograma
    {
        $documento = $this->exigirConsultaFirmadaPropia($cita, $especialista);

        return OrdenPrograma::create([
            'paciente_id' => $cita->paciente_id, 'episodio_origen_id' => $cita->episodio_id, 'hc_documento_id' => $documento->id,
            'horas_ordenadas' => $horas, 'observaciones' => $observaciones, 'estado' => OrdenPrograma::PENDIENTE,
            'autor_id' => $especialista->id,
        ]);
    }

    /**
     * Atiende la orden: abre el episodio de rehabilitacion con su origen (PAC-05) o, si el paciente ya tiene uno
     * abierto, lo enlaza cuando se indica explicitamente.
     */
    public function atenderOrden(OrdenPrograma $orden, User $usuario, ?int $episodioExistente): OrdenPrograma
    {
        return DB::transaction(function () use ($orden, $usuario, $episodioExistente): OrdenPrograma {
            $orden = OrdenPrograma::whereKey($orden->id)->lockForUpdate()->firstOrFail();
            if ($orden->estado !== OrdenPrograma::PENDIENTE) {
                throw new ReglaNegocioException('La orden ya esta '.$orden->estado.'.', 409);
            }

            if ($episodioExistente !== null) {
                $destino = Episodio::whereKey($episodioExistente)->where('paciente_id', $orden->paciente_id)
                    ->where('servicio', Episodio::SERVICIO_REHABILITACION)->first();
                if (! $destino || ! $destino->estaAbierto()) {
                    throw ValidationException::withMessages(['episodio_id' => 'Indique un episodio de rehabilitacion abierto del paciente.']);
                }
            } else {
                $destino = $this->ingresos->abrirEpisodio($orden->paciente, Episodio::SERVICIO_REHABILITACION, $orden->episodio_origen_id);
            }

            $orden->update([
                'estado' => OrdenPrograma::ATENDIDA, 'episodio_destino_id' => $destino->id,
                'atendida_por' => $usuario->id, 'atendida_at' => now(),
            ]);

            return $orden->refresh();
        });
    }

    public function anularOrden(OrdenPrograma $orden, User $usuario, string $motivo): OrdenPrograma
    {
        if ($orden->autor_id !== $usuario->id) {
            throw new ReglaNegocioException('Solo el especialista que la emitio anula la orden.', 403);
        }
        $orden->update([
            'estado' => OrdenPrograma::ANULADA, 'anulada_por' => $usuario->id, 'anulada_at' => now(), 'motivo_anulacion' => $motivo,
        ]);

        return $orden->refresh();
    }

    private function episodioAbierto(Paciente $paciente): Episodio
    {
        $episodio = Episodio::where('paciente_id', $paciente->id)->where('servicio', Episodio::SERVICIO_CONSULTA_EXTERNA)
            ->where('estado', Episodio::ESTADO_ACTIVO)->first();

        return $episodio ?? throw new ReglaNegocioException('El paciente no tiene un episodio activo de consulta externa. Abralo desde el ingreso.');
    }

    private function especialista(Paciente $paciente, int $id): User
    {
        if ($paciente->sede_id === null) {
            throw new ReglaNegocioException('El paciente no tiene sede asignada.');
        }

        return $this->especialistasDeSede((int) $paciente->sede_id)->firstWhere('id', $id)
            ?? throw ValidationException::withMessages(['especialista_id' => 'El especialista no esta activo, no atiende consulta externa o no pertenece a la sede del paciente.']);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function franja(string $fecha, string $hora): array
    {
        $inicio = CarbonImmutable::parse("{$fecha} {$hora}");
        if ($inicio->lt(now())) {
            throw ValidationException::withMessages(['fecha' => 'No se programa una cita en el pasado.']);
        }

        return [$inicio, $inicio->addMinutes(Parametros::int('consulta.duracion_cita_min'))];
    }

    private function exigirSinCruce(int $pacienteId, int $especialistaId, CarbonImmutable $inicio, CarbonImmutable $fin, ?int $excepto = null): void
    {
        $base = fn () => CitaConsulta::whereDate('fecha', $inicio->toDateString())->whereIn('estado', CitaConsulta::VIGENTES)
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto))
            ->where('hora_inicio', '<', $fin->format('H:i:s'))->where('hora_fin', '>', $inicio->format('H:i:s'));

        if ($base()->where('especialista_id', $especialistaId)->exists()) {
            throw ValidationException::withMessages(['hora_inicio' => 'El especialista ya tiene una cita en ese horario.']);
        }
        if ($base()->where('paciente_id', $pacienteId)->exists()) {
            throw ValidationException::withMessages(['hora_inicio' => 'El paciente ya tiene una cita en ese horario.']);
        }
    }

    /** @param list<string> $estados */
    private function exigirEstado(CitaConsulta $cita, array $estados): void
    {
        if (! in_array($cita->estado, $estados, true)) {
            throw new ReglaNegocioException('La cita esta '.$cita->estado.' y no admite este cambio.');
        }
    }

    private function exigirAbiertaSinConsulta(CitaConsulta $cita): void
    {
        $this->exigirEstado($cita, CitaConsulta::ABIERTAS);
        if ($cita->hc_documento_id !== null) {
            throw new ReglaNegocioException('La cita ya tiene una consulta en curso; el especialista debe firmarla.');
        }
    }

    private function exigirConsultaFirmadaPropia(CitaConsulta $cita, User $especialista): HcDocumento
    {
        if ($cita->especialista_id !== $especialista->id) {
            throw new ReglaNegocioException('Solo el especialista de la cita puede hacerlo.', 403);
        }
        $documento = $cita->documento;
        if (! $documento || ! $documento->estaFirmado()) {
            throw new ReglaNegocioException('Primero firme la consulta.');
        }

        return $documento;
    }
}
