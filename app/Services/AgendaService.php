<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ReglaNegocioException;
use App\Models\Asignacion;
use App\Models\Consultorio;
use App\Models\Evolucion;
use App\Models\Sesion;
use App\Models\User;
use App\Support\AlcancePacientes;
use App\Support\Parametros;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Check-in, asignacion en vivo y agenda del dia (AGE-03..08, AGE-10).
 * - Check-in: una sesion programada de hoy pasa a "presente" con hora de llegada. Sin llegada se marca "no asistio".
 * - Asignar o mover (una accion): profesional, consultorio y grupo; la sesion pasa a "en_curso". Retirar la deja
 *   "presente" sin profesional. Todo auditado; nada se borra.
 * - Ultimo profesional (AGE-06) y sugerencia (AGE-07): la sugerencia nunca se aplica sola. Regla propuesta, a
 *   validar: un profesional de la sede distinto del ultimo que atendio al paciente, con menos asignaciones hoy.
 * - Capacidad (AGE-08): por consultorio y franja; alerta bajo el minimo o sobre el maximo (parametros, o la
 *   capacidad propia del consultorio). Alerta, no bloqueo.
 * - "En vivo": el cliente consulta cada N segundos (parametro) y compara `version`.
 */
final class AgendaService
{
    public const ESTADOS_DEL_DIA = [Sesion::PROGRAMADA, Sesion::PRESENTE, Sesion::EN_CURSO, Sesion::ATENDIDA, Sesion::NO_ASISTIO];

    /** Tablero del dia para check-in y asignacion. */
    public function tablero(User $usuario, string $fecha, ?int $sedeId): array
    {
        $consulta = Sesion::whereDate('fecha', $fecha)->whereIn('estado', self::ESTADOS_DEL_DIA)
            ->with(['paciente:id,nombres,apellidos,tipo_documento,cedula,sede_id', 'asignacion.profesional:id,nombre', 'asignacion.consultorio:id,nombre'])
            ->orderBy('hora_inicio')->orderBy('id');
        AlcancePacientes::filtrarPorPaciente($consulta, $usuario);
        if ($sedeId !== null) {
            $consulta->where('sede_id', $sedeId);
        }
        $sesiones = $consulta->get();

        $ultimos = $this->ultimosProfesionales($sesiones->pluck('paciente_id')->unique()->all(), $fecha);
        $cargaHoy = $this->cargaDelDia($fecha);
        $profesionalesPorSede = [];
        foreach ($sesiones->pluck('sede_id')->unique() as $sede) {
            $profesionalesPorSede[$sede] = $sede ? $this->profesionalesDeSede((int) $sede) : collect();
        }

        $filas = $sesiones->map(function (Sesion $s) use ($ultimos, $cargaHoy, $profesionalesPorSede): array {
            $ultimo = $ultimos[$s->paciente_id] ?? null;

            return $this->fila($s) + [
                'ultimo_profesional' => $ultimo,
                'sugerencia' => in_array($s->estado, [Sesion::PRESENTE, Sesion::EN_CURSO], true)
                    ? $this->sugerir($profesionalesPorSede[$s->sede_id] ?? collect(), $ultimo['id'] ?? null, $cargaHoy)
                    : null,
            ];
        })->values();

        return [
            'fecha' => $fecha,
            'version' => $this->version($sesiones),
            'intervalo_actualizacion_seg' => Parametros::int('agenda.intervalo_actualizacion_seg'),
            'sesiones' => $filas,
            'capacidad' => $this->capacidad($sesiones),
        ];
    }

    /** Agenda del profesional: solo sus sesiones asignadas del dia (AGE-10). */
    public function agendaPropia(User $profesional, string $fecha): array
    {
        $sesiones = Sesion::whereDate('fecha', $fecha)->whereIn('estado', self::ESTADOS_DEL_DIA)
            ->whereHas('asignacion', fn ($q) => $q->where('profesional_id', $profesional->id))
            ->with(['paciente:id,nombres,apellidos,tipo_documento,cedula,sede_id', 'asignacion.profesional:id,nombre', 'asignacion.consultorio:id,nombre'])
            ->orderBy('hora_inicio')->orderBy('id')->get();
        $minutos = Parametros::int('agenda.minutos_habilitacion_evolucion');
        $evoluciones = Evolucion::whereIn('sesion_id', $sesiones->pluck('id'))->where('estado', '!=', Evolucion::ANULADA)
            ->get(['id', 'sesion_id', 'estado', 'autor_id'])->keyBy('sesion_id');

        return [
            'fecha' => $fecha,
            'version' => $this->version($sesiones),
            'intervalo_actualizacion_seg' => Parametros::int('agenda.intervalo_actualizacion_seg'),
            'sesiones' => $sesiones->map(fn (Sesion $s) => $this->fila($s) + [
                'evolucion_habilitada_desde' => $s->finAt()->subMinutes($minutos)->toIso8601String(),
                'evolucion_habilitada' => now()->greaterThanOrEqualTo($s->finAt()->subMinutes($minutos)),
                'evolucion' => ($e = $evoluciones->get($s->id)) ? ['id' => $e->id, 'estado' => $e->estado] : null,
            ])->values(),
        ];
    }

    public function checkin(Sesion $sesion, User $usuario): Sesion
    {
        if ($sesion->estado !== Sesion::PROGRAMADA) {
            throw new ReglaNegocioException('Solo una sesion programada recibe la llegada.');
        }
        if (! $sesion->fecha->isToday()) {
            throw new ReglaNegocioException('La llegada se registra el dia de la sesion.');
        }
        $sesion->update(['estado' => Sesion::PRESENTE, 'llegada_at' => now(), 'llegada_por' => $usuario->id]);

        return $sesion->refresh();
    }

    public function noAsistio(Sesion $sesion, ?string $motivo): Sesion
    {
        if ($sesion->estado !== Sesion::PROGRAMADA) {
            throw new ReglaNegocioException('Solo una sesion programada se marca como no asistida.');
        }
        if ($sesion->fecha->isFuture()) {
            throw new ReglaNegocioException('Una sesion futura no se marca como no asistida: cancelela o reprogramela.');
        }
        $sesion->update(['estado' => Sesion::NO_ASISTIO, 'motivo' => $motivo]);

        return $sesion->refresh();
    }

    /** Asigna o mueve en una sola accion. Devuelve la sesion y las alertas de capacidad resultantes. */
    public function asignar(Sesion $sesion, User $coordinador, int $profesionalId, ?int $consultorioId, ?string $grupo): array
    {
        $this->exigirEnAtencionHoy($sesion);
        if (! $this->profesionalesDeSede((int) $sesion->sede_id)->contains('id', $profesionalId)) {
            throw ValidationException::withMessages(['profesional_id' => 'El profesional no esta activo, no registra evoluciones o no pertenece a la sede.']);
        }
        if ($consultorioId !== null && ! Consultorio::whereKey($consultorioId)->where('sede_id', $sesion->sede_id)->where('activo', true)->exists()) {
            throw ValidationException::withMessages(['consultorio_id' => 'El consultorio no existe, esta inactivo o es de otra sede.']);
        }
        $this->exigirSinBorradorAjeno($sesion, $profesionalId);

        DB::transaction(function () use ($sesion, $coordinador, $profesionalId, $consultorioId, $grupo): void {
            Asignacion::updateOrCreate(['sesion_id' => $sesion->id], [
                'profesional_id' => $profesionalId, 'consultorio_id' => $consultorioId,
                'grupo' => $grupo !== null && trim($grupo) !== '' ? trim($grupo) : null, 'asignado_por' => $coordinador->id,
            ]);
            if ($sesion->estado !== Sesion::EN_CURSO) {
                $sesion->update(['estado' => Sesion::EN_CURSO]);
            }
        });

        $sesion->refresh()->load(['asignacion.profesional:id,nombre', 'asignacion.consultorio:id,nombre', 'paciente:id,nombres,apellidos,tipo_documento,cedula,sede_id']);
        $alertas = $consultorioId === null ? [] : array_values(array_filter(
            $this->capacidad(Sesion::whereDate('fecha', $sesion->fecha)->where('sede_id', $sesion->sede_id)
                ->whereIn('estado', [Sesion::EN_CURSO])->with('asignacion.consultorio:id,nombre')->get()),
            fn ($c) => $c['consultorio_id'] === $consultorioId && $c['hora_inicio'] === $sesion->hora_inicio && $c['alerta'] !== null,
        ));

        return ['sesion' => $this->fila($sesion), 'alertas' => $alertas];
    }

    public function retirar(Sesion $sesion, User $coordinador): Sesion
    {
        $this->exigirEnAtencionHoy($sesion);
        $asignacion = $sesion->asignacion;
        if (! $asignacion || $asignacion->profesional_id === null) {
            throw new ReglaNegocioException('La sesion no esta asignada.');
        }
        $this->exigirSinBorradorAjeno($sesion, null);

        DB::transaction(function () use ($sesion, $asignacion, $coordinador): void {
            $asignacion->update(['profesional_id' => null, 'consultorio_id' => null, 'grupo' => null, 'asignado_por' => $coordinador->id]);
            $sesion->update(['estado' => Sesion::PRESENTE]);
        });

        return $sesion->refresh();
    }

    /** Profesionales activos de la sede que registran evoluciones (sin quienes asignan agenda). */
    public function profesionalesDeSede(int $sedeId): \Illuminate\Support\Collection
    {
        return User::where('esta_activo', true)
            ->whereHas('rol.permisos', fn ($q) => $q->where('vista', 'evoluciones.registrar'))
            ->whereDoesntHave('rol.permisos', fn ($q) => $q->where('vista', 'agenda.asignar'))
            ->whereHas('sedes', fn ($q) => $q->where('sedes.id', $sedeId))
            ->orderBy('nombre')->get(['id', 'nombre', 'profesion']);
    }

    private function exigirEnAtencionHoy(Sesion $sesion): void
    {
        if (! in_array($sesion->estado, [Sesion::PRESENTE, Sesion::EN_CURSO], true)) {
            throw new ReglaNegocioException('Solo se asigna un paciente presente (registre primero la llegada).');
        }
        if (! $sesion->fecha->isToday()) {
            throw new ReglaNegocioException('La asignacion es del dia de la sesion.');
        }
    }

    /** Un borrador de evolucion es de su autor: no se mueve la sesion a otro profesional mientras exista. */
    private function exigirSinBorradorAjeno(Sesion $sesion, ?int $nuevoProfesional): void
    {
        $borrador = Evolucion::where('sesion_id', $sesion->id)->where('estado', Evolucion::BORRADOR)->first();
        if ($borrador && $borrador->autor_id !== $nuevoProfesional) {
            throw new ReglaNegocioException('La sesion tiene una evolucion en borrador de su profesional. Debe firmarse o anularse antes de moverla.', 409);
        }
    }

    /** @return array<int, array{id: int, nombre: string, fecha: string}> por paciente, el profesional de su ultima sesion atendida antes de la fecha */
    private function ultimosProfesionales(array $pacientes, string $fecha): array
    {
        if ($pacientes === []) {
            return [];
        }
        $filas = DB::table('sesiones')->join('asignaciones', 'asignaciones.sesion_id', '=', 'sesiones.id')
            ->join('usuarios', 'usuarios.id', '=', 'asignaciones.profesional_id')
            ->whereIn('sesiones.paciente_id', $pacientes)->where('sesiones.estado', Sesion::ATENDIDA)
            ->whereDate('sesiones.fecha', '<', $fecha)
            ->orderByDesc('sesiones.fecha')->orderByDesc('sesiones.hora_inicio')
            ->get(['sesiones.paciente_id', 'sesiones.fecha', 'usuarios.id', 'usuarios.nombre']);

        $ultimos = [];
        foreach ($filas as $f) {
            $ultimos[(int) $f->paciente_id] ??= ['id' => (int) $f->id, 'nombre' => $f->nombre, 'fecha' => substr((string) $f->fecha, 0, 10)];
        }

        return $ultimos;
    }

    /** @return array<int, int> asignaciones vigentes por profesional en la fecha */
    private function cargaDelDia(string $fecha): array
    {
        return Asignacion::whereNotNull('profesional_id')
            ->whereHas('sesion', fn ($q) => $q->whereDate('fecha', $fecha)->whereIn('estado', [Sesion::EN_CURSO, Sesion::ATENDIDA]))
            ->selectRaw('profesional_id, count(*) as total')->groupBy('profesional_id')->pluck('total', 'profesional_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    private function sugerir(\Illuminate\Support\Collection $profesionales, ?int $ultimoId, array $carga): ?array
    {
        $candidato = $profesionales->reject(fn ($p) => $p->id === $ultimoId)
            ->sortBy(fn ($p) => sprintf('%05d-%s', $carga[$p->id] ?? 0, $p->nombre))->first();

        return $candidato ? ['id' => $candidato->id, 'nombre' => $candidato->nombre, 'motivo' => 'Distinto del ultimo profesional y con menos asignaciones hoy (sugerencia, no se aplica sola)'] : null;
    }

    /** @param  Collection<int, Sesion>  $sesiones */
    private function capacidad(Collection $sesiones): array
    {
        $minimo = Parametros::int('agenda.capacidad_consultorio_min');
        $maximo = Parametros::int('agenda.capacidad_consultorio_max');
        $grupos = [];
        foreach ($sesiones as $s) {
            $a = $s->asignacion;
            if ($s->estado !== Sesion::EN_CURSO || ! $a || $a->consultorio_id === null) {
                continue;
            }
            $clave = $a->consultorio_id.'|'.$s->hora_inicio;
            $grupos[$clave] ??= ['consultorio_id' => $a->consultorio_id, 'consultorio' => $a->consultorio?->nombre, 'hora_inicio' => $s->hora_inicio, 'pacientes' => 0];
            $grupos[$clave]['pacientes']++;
        }
        $propias = Consultorio::whereKey(array_column($grupos, 'consultorio_id'))->pluck('capacidad_maxima', 'id');

        return array_values(array_map(function (array $g) use ($minimo, $maximo, $propias): array {
            $max = $propias[$g['consultorio_id']] ?? $maximo;
            $g += ['minimo' => $minimo, 'maximo' => (int) $max];
            $g['alerta'] = $g['pacientes'] > $max ? 'excede_maximo' : ($g['pacientes'] < $minimo ? 'bajo_minimo' : null);

            return $g;
        }, $grupos));
    }

    /** Huella del estado del dia: cambia cuando cambia una sesion o su asignacion. */
    private function version(Collection $sesiones): string
    {
        return sha1($sesiones->map(fn (Sesion $s) => [$s->id, $s->estado, (string) $s->updated_at, (string) $s->asignacion?->updated_at,
            $s->asignacion?->profesional_id, $s->asignacion?->consultorio_id, $s->asignacion?->grupo])->toJson());
    }

    /** @return array<string, mixed> */
    private function fila(Sesion $s): array
    {
        $p = $s->paciente;
        $a = $s->asignacion;

        return [
            'id' => $s->id, 'paciente_id' => $s->paciente_id, 'episodio_id' => $s->episodio_id, 'sede_id' => $s->sede_id,
            'fecha' => $s->fecha->toDateString(), 'hora_inicio' => $s->hora_inicio, 'hora_fin' => $s->hora_fin,
            'estado' => $s->estado, 'llegada_at' => optional($s->llegada_at)->toIso8601String(),
            'paciente' => $p ? ['id' => $p->id, 'nombre' => trim($p->nombres.' '.$p->apellidos), 'documento' => trim($p->tipo_documento.' '.$p->cedula)] : null,
            'asignacion' => $a && $a->profesional_id ? [
                'profesional' => ['id' => $a->profesional_id, 'nombre' => $a->profesional?->nombre],
                'consultorio' => $a->consultorio_id ? ['id' => $a->consultorio_id, 'nombre' => $a->consultorio?->nombre] : null,
                'grupo' => $a->grupo,
            ] : null,
        ];
    }
}
