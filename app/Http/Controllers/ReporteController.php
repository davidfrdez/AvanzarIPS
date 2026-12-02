<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Exports\TablaExport;
use App\Models\Eps;
use App\Services\ReporteHorasService;
use App\Services\ReporteIndicadoresService;
use App\Support\AlcancePacientes;
use App\Support\Auditoria;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reportes del bloque 4c: horas por paciente y mes (REP-01), planilla mensual de asistencia por EPS (REP-02) e
 * indicadores con filtros (REP-05 parcial, REP-06). Alcance por sede en todo. Las descargas exigen ademas
 * `datos.exportar` (Excel) y quedan auditadas sin datos personales.
 */
class ReporteController extends Controller
{
    public function __construct(
        private readonly ReporteHorasService $horas,
        private readonly ReporteIndicadoresService $indicadores,
    ) {
    }

    public function horas(Request $request): JsonResponse
    {
        [$anio, $mes, $filtros] = $this->periodo($request);

        return response()->json(['data' => $this->horas->horasMes($request->user(), $anio, $mes, $filtros)]);
    }

    public function planilla(Request $request): Response
    {
        [$anio, $mes, $filtros] = $this->periodo($request);
        $formato = $request->validate(['formato' => ['required', Rule::in(['xlsx', 'pdf'])]])['formato'];
        if ($formato === 'xlsx') {
            abort_unless($request->user()->tienePermiso('datos.exportar'), 403, 'No tiene permiso para exportar a Excel.');
        }

        $datos = $this->horas->horasMes($request->user(), $anio, $mes, $filtros);
        $eps = isset($filtros['eps_id']) ? Eps::whereKey($filtros['eps_id'])->value('nombre') : null;
        $nombre = sprintf('planilla_asistencia_%04d_%02d%s.%s', $anio, $mes, $filtros['eps_id'] ?? null ? '_eps'.$filtros['eps_id'] : '', $formato);
        Auditoria::registrar(AccionAuditoria::EXPORTAR, 'reportes', 0, [
            'reporte' => 'planilla_asistencia', 'formato' => $formato, 'anio' => $anio, 'mes' => $mes,
            'eps_id' => $filtros['eps_id'] ?? null, 'filas' => count($datos['filas']),
        ]);

        if ($formato === 'pdf') {
            return Pdf::loadView('pdf.planilla_asistencia', ['d' => $datos, 'eps' => $eps])->setPaper('legal', 'landscape')->download($nombre);
        }

        $dias = range(1, $datos['dias_mes']);
        $encabezados = [
            'Tipo ID', 'Número', 'Nombre', 'Edad', 'EPS', 'Horas autorizadas', 'Novedad', 'CUPS (autorización)',
            ...array_map('strval', $dias), 'Total horas', 'No. autorizaciones', 'Hallazgos de auditoría', 'Observaciones IPS',
        ];
        $filas = array_map(function (array $f) use ($dias): array {
            $porDia = (array) $f['por_dia'];

            return [
                $f['tipo_documento'], $f['documento'], $f['nombre'], $f['edad'], $f['eps'], $f['horas_autorizadas'], $f['novedad'],
                implode(', ', $f['cups']), ...array_map(fn ($d) => $porDia[$d] ?? null, $dias),
                $f['realizadas'], implode(', ', $f['autorizaciones']), null, null,
            ];
        }, $datos['filas']);

        return Excel::download(new TablaExport(sprintf('Planilla %02d-%04d', $mes, $anio), $encabezados, $filas), $nombre);
    }

    public function indicadores(Request $request): JsonResponse
    {
        [$desde, $hasta, $filtros] = $this->rango($request);

        return response()->json(['data' => $this->indicadores->resumen($request->user(), $desde, $hasta, $filtros)]);
    }

    public function indicadoresExcel(Request $request): Response
    {
        abort_unless($request->user()->tienePermiso('datos.exportar'), 403, 'No tiene permiso para exportar a Excel.');
        [$desde, $hasta, $filtros] = $this->rango($request);
        $r = $this->indicadores->resumen($request->user(), $desde, $hasta, $filtros);

        $filas = [];
        foreach ((array) $r['rehabilitacion']['sesiones_por_estado'] as $estado => $n) {
            $filas[] = ['Rehabilitación', 'Sesiones', $estado, $n];
        }
        $filas[] = ['Rehabilitación', 'Pacientes con sesiones', '', $r['rehabilitacion']['pacientes_con_sesiones']];
        $filas[] = ['Rehabilitación', 'Evoluciones firmadas', '', $r['rehabilitacion']['evoluciones_firmadas']];
        foreach ($r['rehabilitacion']['evoluciones_por_area'] as $x) {
            $filas[] = ['Rehabilitación', 'Evoluciones por área', $x['area'], $x['total']];
        }
        foreach ($r['rehabilitacion']['evoluciones_por_profesional'] as $x) {
            $filas[] = ['Rehabilitación', 'Evoluciones por profesional', $x['profesional'], $x['total']];
        }
        foreach ((array) $r['consulta_externa']['citas_por_estado'] as $estado => $n) {
            $filas[] = ['Consulta externa', 'Citas', $estado, $n];
        }
        $filas[] = ['Consulta externa', 'Controles pendientes', '', $r['consulta_externa']['controles_pendientes']];
        $filas[] = ['Consulta externa', 'Controles vencidos', '', $r['consulta_externa']['controles_vencidos']];
        foreach ((array) $r['consulta_externa']['ordenes_por_estado'] as $estado => $n) {
            $filas[] = ['Consulta externa', 'Órdenes de programa', $estado, $n];
        }

        Auditoria::registrar(AccionAuditoria::EXPORTAR, 'reportes', 0, ['reporte' => 'indicadores', 'desde' => $desde, 'hasta' => $hasta]);

        return Excel::download(new TablaExport('Indicadores', ['Servicio', 'Indicador', 'Detalle', 'Total'], $filas), "indicadores_{$desde}_{$hasta}.xlsx");
    }

    /** @return array{0: int, 1: int, 2: array<string, int>} */
    private function periodo(Request $request): array
    {
        $d = $request->validate([
            'anio' => ['required', 'integer', 'min:2020', 'max:2100'], 'mes' => ['required', 'integer', 'min:1', 'max:12'],
            'eps_id' => ['sometimes', 'nullable', 'integer'], 'sede_id' => ['sometimes', 'nullable', 'integer'],
            'paciente_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $this->exigirSede($request, $d['sede_id'] ?? null);

        return [(int) $d['anio'], (int) $d['mes'], array_map('intval', array_filter(array_intersect_key($d, array_flip(['eps_id', 'sede_id', 'paciente_id']))))];
    }

    /** @return array{0: string, 1: string, 2: array<string, int>} */
    private function rango(Request $request): array
    {
        $d = $request->validate([
            'desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'eps_id' => ['sometimes', 'nullable', 'integer'], 'sede_id' => ['sometimes', 'nullable', 'integer'],
            'profesional_id' => ['sometimes', 'nullable', 'integer'], 'area_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        abort_if(now()->parse($d['desde'])->diffInDays(now()->parse($d['hasta'])) > 366, 422, 'El rango maximo es de un año.');
        $this->exigirSede($request, $d['sede_id'] ?? null);

        return [$d['desde'], $d['hasta'], array_map('intval', array_filter(array_intersect_key($d, array_flip(['eps_id', 'sede_id', 'profesional_id', 'area_id']))))];
    }

    private function exigirSede(Request $request, mixed $sedeId): void
    {
        abort_if($sedeId !== null && ! AlcancePacientes::puedeUsarSede($request->user(), (int) $sedeId), 404);
    }
}
