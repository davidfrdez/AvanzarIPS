<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Autorizacion;
use App\Models\Episodio;
use App\Models\Evolucion;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Models\User;
use App\Support\AlcancePacientes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Horas por paciente y mes (REP-01) y planilla mensual de asistencia (REP-02), derivadas de sesiones, evoluciones y
 * autorizaciones (sin tablas duplicadas, 05-modelo-datos 3.10).
 * - Hora realizada = sesion con evolucion firmada; 1 sesion = 1 hora (decision 60 C4, A12 provisional).
 * - Horas autorizadas = suma de las autorizaciones activas cuya vigencia toca el mes (misma regla que 4b.4).
 * - El CUPS se muestra tal como se registro en la autorizacion: no se deriva (N3).
 * - No se calculan porcentajes de cumplimiento ni rangos 100/80/50 (decision 60 C3, N4).
 */
final class ReporteHorasService
{
    public const REGLA_HORAS = 'Hora realizada = sesion con evolucion firmada; 1 sesion = 1 hora (provisional, A12)';

    /**
     * @param  array{eps_id?: int|null, sede_id?: int|null, paciente_id?: int|null}  $filtros
     * @return array{anio: int, mes: int, dias_mes: int, regla_horas: string, filas: list<array<string, mixed>>, totales: array<string, int>}
     */
    public function horasMes(User $usuario, int $anio, int $mes, array $filtros = []): array
    {
        $inicio = CarbonImmutable::create($anio, $mes, 1)->startOfDay();
        $fin = $inicio->endOfMonth();

        // Episodios de rehabilitacion con sesiones en el mes o con una autorizacion activa que toca el mes.
        $conSesiones = Sesion::whereDate('fecha', '>=', $inicio)->whereDate('fecha', '<=', $fin)->distinct()->pluck('episodio_id');
        $conAutorizacion = Autorizacion::where('estado', Autorizacion::ACTIVA)
            ->whereDate('vigencia_desde', '<=', $fin)->whereDate('vigencia_hasta', '>=', $inicio)->distinct()->pluck('episodio_id');

        $episodios = Episodio::whereIn('id', $conSesiones->merge($conAutorizacion)->unique()->values())
            ->where('servicio', Episodio::SERVICIO_REHABILITACION)
            ->whereIn('paciente_id', AlcancePacientes::filtrarPacientes(Paciente::query(), $usuario)
                ->when(! empty($filtros['eps_id']), fn ($q) => $q->where('eps_id', $filtros['eps_id']))
                ->when(! empty($filtros['sede_id']), fn ($q) => $q->where('sede_id', $filtros['sede_id']))
                ->when(! empty($filtros['paciente_id']), fn ($q) => $q->whereKey($filtros['paciente_id']))
                ->select('id'))
            ->with(['paciente' => fn ($q) => $q->with(['epsCatalogo:id,nombre', 'sede:id,nombre'])])
            ->get();

        $ids = $episodios->pluck('id');
        $sesiones = Sesion::whereIn('episodio_id', $ids)->whereDate('fecha', '>=', $inicio)->whereDate('fecha', '<=', $fin)
            ->get(['id', 'episodio_id', 'fecha', 'estado'])->groupBy('episodio_id');
        $conEvolucion = Evolucion::where('estado', Evolucion::FIRMADA)
            ->whereIn('sesion_id', $sesiones->flatten()->pluck('id'))->pluck('sesion_id')->flip();
        $autorizaciones = Autorizacion::whereIn('episodio_id', $ids)->where('estado', Autorizacion::ACTIVA)
            ->whereDate('vigencia_desde', '<=', $fin)->whereDate('vigencia_hasta', '>=', $inicio)
            ->get(['id', 'episodio_id', 'numero', 'horas_autorizadas', 'cups'])->groupBy('episodio_id');

        $filas = $episodios->map(function (Episodio $e) use ($sesiones, $conEvolucion, $autorizaciones, $inicio, $fin): array {
            /** @var Collection<int, Sesion> $propias */
            $propias = $sesiones->get($e->id, collect());
            $auts = $autorizaciones->get($e->id, collect());
            $porDia = [];
            $realizadas = 0;
            foreach ($propias as $s) {
                if ($conEvolucion->has($s->id)) {
                    $dia = (int) $s->fecha->format('j');
                    $porDia[$dia] = ($porDia[$dia] ?? 0) + 1;
                    $realizadas++;
                }
            }
            ksort($porDia);
            $p = $e->paciente;

            return [
                'paciente_id' => $p->id, 'episodio_id' => $e->id,
                'tipo_documento' => $p->tipo_documento, 'documento' => $p->cedula,
                'nombre' => trim($p->nombres.' '.$p->apellidos),
                'edad' => $p->fecha_nacimiento ? (int) CarbonImmutable::parse($p->fecha_nacimiento)->diffInYears($fin) : null,
                'eps' => $p->epsCatalogo?->nombre ?? $p->eps, 'eps_id' => $p->eps_id, 'sede' => $p->sede?->nombre,
                // Propuesta a validar: "NUEVO" si el episodio se abrio en el mes.
                'novedad' => $e->abierto_at && $e->abierto_at->between($inicio, $fin) ? 'NUEVO' : null,
                'horas_autorizadas' => (int) $auts->sum('horas_autorizadas'),
                'autorizaciones' => $auts->pluck('numero')->values()->all(),
                'cups' => $auts->pluck('cups')->filter()->unique()->values()->all(),
                'programadas' => $propias->whereIn('estado', Sesion::VIGENTES)->count(),
                'realizadas' => $realizadas,
                'inasistencias' => $propias->where('estado', Sesion::NO_ASISTIO)->count(),
                'canceladas' => $propias->where('estado', Sesion::CANCELADA)->count(),
                'por_dia' => (object) $porDia,
            ];
        })->sortBy([['eps', 'asc'], ['nombre', 'asc']])->values()->all();

        $totales = [];
        foreach (['horas_autorizadas', 'programadas', 'realizadas', 'inasistencias', 'canceladas'] as $k) {
            $totales[$k] = array_sum(array_column($filas, $k));
        }

        return [
            'anio' => $anio, 'mes' => $mes, 'dias_mes' => $inicio->daysInMonth, 'regla_horas' => self::REGLA_HORAS,
            'filas' => $filas, 'totales' => $totales,
        ];
    }
}
