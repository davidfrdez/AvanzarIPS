<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\CitaConsulta;
use App\Models\OrdenPrograma;
use App\Models\Paciente;
use App\Services\ConsultaExternaService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Ordenes de remision a rehabilitacion desde la consulta externa (4c.3, CEX-03). El especialista las emite y anula
 * (solo las suyas); Admision o Coordinacion las atiende abriendo el episodio de rehabilitacion.
 */
class OrdenProgramaController extends Controller
{
    public function __construct(private readonly ConsultaExternaService $servicio)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate(['estado' => ['sometimes', Rule::in([OrdenPrograma::PENDIENTE, OrdenPrograma::ATENDIDA, OrdenPrograma::ANULADA])]]);
        $usuario = $request->user();

        $lista = AlcancePacientes::filtrarPorPaciente(OrdenPrograma::query(), $usuario)
            ->when(CitaConsultaController::esEspecialista($usuario), fn ($q) => $q->where('autor_id', $usuario->id))
            ->where('estado', $datos['estado'] ?? OrdenPrograma::PENDIENTE)
            ->with(['paciente:id,nombres,apellidos,tipo_documento,cedula', 'autor:id,nombre'])
            ->orderBy('created_at')->limit(500)->get()->map(fn (OrdenPrograma $o) => $this->presentar($o));

        return response()->json(['data' => $lista]);
    }

    public function delPaciente(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $lista = OrdenPrograma::where('paciente_id', $paciente->id)->with(['paciente:id,nombres,apellidos,tipo_documento,cedula', 'autor:id,nombre'])
            ->orderByDesc('created_at')->get()->map(fn (OrdenPrograma $o) => $this->presentar($o));

        return response()->json(['data' => $lista]);
    }

    public function store(Request $request, CitaConsulta $cita): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $cita->paciente_id);
        abort_if($cita->especialista_id !== $request->user()->id, 404, 'Cita no encontrada.');
        $datos = $request->validate([
            'horas_ordenadas' => ['required', 'integer', 'min:1', 'max:744'], 'observaciones' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);
        $orden = $this->servicio->ordenarPrograma($cita, $request->user(), (int) $datos['horas_ordenadas'], $datos['observaciones'] ?? null);

        return response()->json(['data' => $this->presentar($orden)], 201);
    }

    public function atender(Request $request, OrdenPrograma $orden): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $orden->paciente_id);
        $datos = $request->validate(['episodio_id' => ['sometimes', 'nullable', 'integer']]);
        $orden = $this->servicio->atenderOrden($orden, $request->user(), isset($datos['episodio_id']) ? (int) $datos['episodio_id'] : null);

        return response()->json(['data' => $this->presentar($orden)]);
    }

    public function anular(Request $request, OrdenPrograma $orden): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $orden->paciente_id);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']]);

        return response()->json(['data' => $this->presentar($this->servicio->anularOrden($orden, $request->user(), $datos['motivo']))]);
    }

    /** @return array<string, mixed> */
    private function presentar(OrdenPrograma $o): array
    {
        $o->loadMissing(['paciente:id,nombres,apellidos,tipo_documento,cedula', 'autor:id,nombre']);
        $p = $o->paciente;

        return [
            'id' => $o->id, 'paciente_id' => $o->paciente_id, 'episodio_origen_id' => $o->episodio_origen_id,
            'hc_documento_id' => $o->hc_documento_id, 'horas_ordenadas' => $o->horas_ordenadas, 'observaciones' => $o->observaciones,
            'estado' => $o->estado, 'episodio_destino_id' => $o->episodio_destino_id,
            'atendida_at' => $o->atendida_at?->toIso8601String(), 'anulada_at' => $o->anulada_at?->toIso8601String(),
            'motivo_anulacion' => $o->motivo_anulacion, 'created_at' => $o->created_at?->toIso8601String(),
            'autor' => $o->autor?->only(['id', 'nombre']),
            'paciente' => $p ? ['id' => $p->id, 'nombre' => trim($p->nombres.' '.$p->apellidos), 'documento' => trim($p->tipo_documento.' '.$p->cedula)] : null,
        ];
    }
}
