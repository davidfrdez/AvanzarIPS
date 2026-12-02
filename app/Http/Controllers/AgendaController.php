<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Sesion;
use App\Services\AgendaService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Check-in, tablero de asignacion y agenda del profesional (4b.5). Permiso + alcance por sede en cada ruta.
 * La agenda propia solo devuelve lo asignado al usuario (decision 48).
 */
class AgendaController extends Controller
{
    public function __construct(private readonly AgendaService $servicio)
    {
    }

    public function tablero(Request $request): JsonResponse
    {
        $datos = $request->validate(['fecha' => ['sometimes', 'date_format:Y-m-d'], 'sede_id' => ['sometimes', 'integer']]);
        $sede = isset($datos['sede_id']) ? (int) $datos['sede_id'] : null;
        abort_if($sede !== null && ! AlcancePacientes::puedeUsarSede($request->user(), $sede), 404);

        return response()->json(['data' => $this->servicio->tablero($request->user(), $datos['fecha'] ?? now()->toDateString(), $sede)]);
    }

    public function mia(Request $request): JsonResponse
    {
        $datos = $request->validate(['fecha' => ['sometimes', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->servicio->agendaPropia($request->user(), $datos['fecha'] ?? now()->toDateString())]);
    }

    public function profesionales(Request $request): JsonResponse
    {
        $datos = $request->validate(['sede_id' => ['required', 'integer']]);
        abort_unless(AlcancePacientes::puedeUsarSede($request->user(), (int) $datos['sede_id']), 404);

        return response()->json(['data' => $this->servicio->profesionalesDeSede((int) $datos['sede_id'])]);
    }

    public function checkin(Request $request, Sesion $sesion): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $sesion->paciente_id);

        return response()->json(['data' => $this->servicio->checkin($sesion, $request->user())]);
    }

    public function noAsistio(Request $request, Sesion $sesion): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $sesion->paciente_id);
        $datos = $request->validate(['motivo' => ['sometimes', 'nullable', 'string', 'max:1000']]);

        return response()->json(['data' => $this->servicio->noAsistio($sesion, $datos['motivo'] ?? null)]);
    }

    public function asignar(Request $request, Sesion $sesion): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $sesion->paciente_id);
        $datos = $request->validate([
            'profesional_id' => ['required', 'integer'],
            'consultorio_id' => ['sometimes', 'nullable', 'integer'],
            'grupo' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        return response()->json(['data' => $this->servicio->asignar(
            $sesion, $request->user(), (int) $datos['profesional_id'],
            isset($datos['consultorio_id']) ? (int) $datos['consultorio_id'] : null, $datos['grupo'] ?? null,
        )]);
    }

    public function retirar(Request $request, Sesion $sesion): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $sesion->paciente_id);

        return response()->json(['data' => $this->servicio->retirar($sesion, $request->user())]);
    }
}
