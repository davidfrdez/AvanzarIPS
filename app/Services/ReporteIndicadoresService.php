<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\CitaConsulta;
use App\Models\ControlConsulta;
use App\Models\Evolucion;
use App\Models\OrdenPrograma;
use App\Models\Paciente;
use App\Models\Sesion;
use App\Models\User;
use App\Support\AlcancePacientes;
use Illuminate\Database\Eloquent\Builder;

/**
 * Indicadores y reportes con filtros (REP-05 parcial, REP-06). Solo cifras base: conteos de sesiones, evoluciones,
 * citas, controles y ordenes en un rango. NO se calculan porcentajes de cumplimiento ni rangos 100/80/50
 * (decision 60 C3): dependen de la formula oficial (N4).
 */
final class ReporteIndicadoresService
{
    /**
     * @param  array{eps_id?: int|null, sede_id?: int|null, profesional_id?: int|null, area_id?: int|null}  $f
     * @return array<string, mixed>
     */
    public function resumen(User $usuario, string $desde, string $hasta, array $f = []): array
    {
        $pacientes = AlcancePacientes::filtrarPacientes(Paciente::query(), $usuario)
            ->when(! empty($f['eps_id']), fn ($q) => $q->where('eps_id', $f['eps_id']))
            ->when(! empty($f['sede_id']), fn ($q) => $q->where('sede_id', $f['sede_id']))
            ->select('id');
        $rango = fn (Builder $q, string $col = 'fecha') => $q->whereDate($col, '>=', $desde)->whereDate($col, '<=', $hasta);

        $sesiones = $rango(Sesion::query())->whereIn('paciente_id', $pacientes)
            ->when(! empty($f['profesional_id']), fn ($q) => $q->whereHas('asignacion', fn ($a) => $a->where('profesional_id', $f['profesional_id'])));
        $sesionesPorEstado = (clone $sesiones)->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado')->map(fn ($n) => (int) $n);

        $evoluciones = Evolucion::where('evoluciones.estado', Evolucion::FIRMADA)
            ->whereIn('evoluciones.paciente_id', $pacientes)
            ->join('sesiones', 'sesiones.id', '=', 'evoluciones.sesion_id')
            ->whereDate('sesiones.fecha', '>=', $desde)->whereDate('sesiones.fecha', '<=', $hasta)
            ->when(! empty($f['profesional_id']), fn ($q) => $q->where('evoluciones.autor_id', $f['profesional_id']))
            ->when(! empty($f['area_id']), fn ($q) => $q->where('evoluciones.area_id', $f['area_id']));
        $porArea = (clone $evoluciones)->join('areas_intervencion', 'areas_intervencion.id', '=', 'evoluciones.area_id')
            ->selectRaw('areas_intervencion.nombre as area, count(*) as total')->groupBy('areas_intervencion.nombre')
            ->orderBy('area')->get()->map(fn ($r) => ['area' => $r->area, 'total' => (int) $r->total]);
        $porProfesional = (clone $evoluciones)->join('usuarios', 'usuarios.id', '=', 'evoluciones.autor_id')
            ->selectRaw('usuarios.nombre as profesional, count(*) as total')->groupBy('usuarios.nombre')
            ->orderBy('profesional')->get()->map(fn ($r) => ['profesional' => $r->profesional, 'total' => (int) $r->total]);

        $citas = $rango(CitaConsulta::query())->whereIn('paciente_id', $pacientes)
            ->when(! empty($f['profesional_id']), fn ($q) => $q->where('especialista_id', $f['profesional_id']));
        $citasPorEstado = (clone $citas)->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado')->map(fn ($n) => (int) $n);

        $controles = ControlConsulta::whereIn('paciente_id', $pacientes)->where('estado', ControlConsulta::PENDIENTE);
        $ordenes = OrdenPrograma::whereIn('paciente_id', $pacientes)
            ->whereDate('created_at', '>=', $desde)->whereDate('created_at', '<=', $hasta)
            ->selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado')->map(fn ($n) => (int) $n);

        return [
            'desde' => $desde, 'hasta' => $hasta, 'filtros' => (object) array_filter($f),
            'nota' => 'Cifras base sin porcentajes: la formula de cumplimiento y los rangos 100/80/50 dependen de N4.',
            'rehabilitacion' => [
                'sesiones_por_estado' => (object) $sesionesPorEstado->all(),
                'pacientes_con_sesiones' => (clone $sesiones)->distinct()->count('paciente_id'),
                'evoluciones_firmadas' => (clone $evoluciones)->count(),
                'evoluciones_por_area' => $porArea,
                'evoluciones_por_profesional' => $porProfesional,
            ],
            'consulta_externa' => [
                'citas_por_estado' => (object) $citasPorEstado->all(),
                'controles_pendientes' => (clone $controles)->count(),
                'controles_vencidos' => (clone $controles)->whereDate('fecha_sugerida', '<', today())->count(),
                'ordenes_por_estado' => (object) $ordenes->all(),
            ],
        ];
    }
}
