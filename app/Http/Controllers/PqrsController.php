<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Pqrs;
use App\Services\PqrsService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Bandeja interna de PQRS (Etapa 5, E3): lista dentro del alcance por sede, tramitar, responder y cerrar. */
class PqrsController extends Controller
{
    public function __construct(private readonly PqrsService $servicio)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'estado' => ['sometimes', 'nullable', Rule::in([Pqrs::RECIBIDA, Pqrs::EN_TRAMITE, Pqrs::RESPONDIDA, Pqrs::CERRADA, 'abiertas'])],
            'vencidas' => ['sometimes', 'boolean'],
        ]);
        $estado = $datos['estado'] ?? 'abiertas';

        $lista = AlcancePacientes::filtrarPorPaciente(Pqrs::query(), $request->user())
            ->when($estado === 'abiertas', fn ($q) => $q->whereIn('estado', Pqrs::ABIERTAS), fn ($q) => $q->where('estado', $estado))
            ->when($request->boolean('vencidas'), fn ($q) => $q->whereIn('estado', Pqrs::ABIERTAS)->whereDate('vence_el', '<', now()->toDateString()))
            ->with(['paciente:id,nombres,apellidos', 'usuario:id,nombre'])
            ->orderBy('vence_el')->orderBy('id')->limit(500)->get()
            ->map(fn (Pqrs $p) => PortalController::presentarPqrs($p, true));

        return response()->json(['data' => $lista]);
    }

    public function show(Request $request, Pqrs $pqrs): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $pqrs->paciente_id);

        return response()->json(['data' => PortalController::presentarPqrs($pqrs->load(['paciente:id,nombres,apellidos', 'usuario:id,nombre']), true)]);
    }

    public function tramitar(Request $request, Pqrs $pqrs): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $pqrs->paciente_id);
        $datos = $request->validate(['nota' => ['sometimes', 'nullable', 'string', 'max:2000']]);

        return $this->respuesta($this->servicio->tramitar($pqrs, $request->user(), $datos['nota'] ?? null));
    }

    public function responder(Request $request, Pqrs $pqrs): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $pqrs->paciente_id);
        $datos = $request->validate(['respuesta' => ['required', 'string', 'min:10', 'max:5000']]);

        return $this->respuesta($this->servicio->responder($pqrs, $request->user(), $datos['respuesta']));
    }

    public function cerrar(Request $request, Pqrs $pqrs): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $pqrs->paciente_id);

        return $this->respuesta($this->servicio->cerrar($pqrs, $request->user()));
    }

    private function respuesta(Pqrs $p): JsonResponse
    {
        return response()->json(['data' => PortalController::presentarPqrs($p->load(['paciente:id,nombres,apellidos', 'usuario:id,nombre']), true)]);
    }
}
