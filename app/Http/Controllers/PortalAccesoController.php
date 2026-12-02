<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Paciente;
use App\Models\PortalAcceso;
use App\Services\PortalService;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Gestion interna de accesos al portal desde la ficha del paciente (Etapa 5, E1): Admision invita, reenvia y revoca. */
class PortalAccesoController extends Controller
{
    public function __construct(private readonly PortalService $servicio)
    {
    }

    public function index(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $lista = PortalAcceso::where('paciente_id', $paciente->id)
            ->with(['usuario:id,nombre,correo,esta_activo', 'responsable:id,nombre,parentesco,activo'])
            ->orderByDesc('id')->get()->map(fn (PortalAcceso $a) => $this->presentar($a));

        return response()->json(['data' => $lista]);
    }

    public function store(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate(['responsable_id' => ['sometimes', 'nullable', 'integer']]);
        $r = $this->servicio->invitar($paciente, isset($datos['responsable_id']) ? (int) $datos['responsable_id'] : null, $request->user());

        return response()->json(['data' => $this->presentar($r['acceso']->load(['usuario', 'responsable'])), 'codigo_enviado' => $r['codigo_enviado']], 201);
    }

    public function reenviar(Request $request, PortalAcceso $acceso): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $acceso->paciente_id);
        $this->servicio->reenviar($acceso);

        return response()->json(['status' => 'success', 'message' => 'Se envió un nuevo código de activación.']);
    }

    public function revocar(Request $request, PortalAcceso $acceso): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $acceso->paciente_id);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']]);
        $acceso = $this->servicio->revocar($acceso, $datos['motivo'], $request->user());

        return response()->json(['data' => $this->presentar($acceso->load(['usuario', 'responsable']))]);
    }

    /** @return array<string, mixed> */
    private function presentar(PortalAcceso $a): array
    {
        return [
            'id' => $a->id, 'estado' => $a->estado, 'paciente_id' => $a->paciente_id,
            'persona' => $a->responsable_id ? 'responsable' : 'paciente',
            'responsable' => $a->responsable ? ['id' => $a->responsable->id, 'nombre' => $a->responsable->nombre,
                'parentesco' => $a->responsable->parentesco, 'activo' => (bool) $a->responsable->activo] : null,
            'usuario' => $a->usuario ? ['nombre' => $a->usuario->nombre, 'correo' => $a->usuario->correo, 'activo' => (bool) $a->usuario->esta_activo] : null,
            'invitado_at' => $a->invitado_at?->toIso8601String(), 'activado_at' => $a->activado_at?->toIso8601String(),
            'revocado_at' => $a->revocado_at?->toIso8601String(), 'motivo_revocacion' => $a->motivo_revocacion,
        ];
    }
}
