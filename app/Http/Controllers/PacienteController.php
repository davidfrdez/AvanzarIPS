<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StorePacienteRequest;
use App\Http\Requests\UpdatePacienteRequest;
use App\Http\Resources\PacienteResource;
use App\Http\Resources\ResponsableResource;
use App\Models\Paciente;
use App\Models\Responsable;
use App\Services\Contracts\PacienteServiceInterface;
use App\Support\AlcancePacientes;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Registro administrativo de pacientes. Alcance por sede (decision 39): fuera de alcance responde 404. */
class PacienteController extends Controller
{
    public function __construct(
        protected readonly PacienteServiceInterface $pacienteService
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $filtros = $request->validate([
            'buscar' => ['sometimes', 'nullable', 'string', 'max:100'],
            'sede_id' => ['sometimes', 'nullable', 'integer'],
            'eps_id' => ['sometimes', 'nullable', 'integer'],
            'documento_provisional' => ['sometimes', 'boolean'],
            'por_pagina' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        return PacienteResource::collection(
            $this->pacienteService->listar($request->user(), $filtros, (int) ($filtros['por_pagina'] ?? 25))
        );
    }

    public function show(Request $request, Paciente $paciente): PacienteResource
    {
        AlcancePacientes::exigir($request->user(), $paciente);

        return new PacienteResource($paciente->load(['sede', 'epsCatalogo', 'responsables']));
    }

    public function store(StorePacienteRequest $request): JsonResponse
    {
        $paciente = $this->pacienteService->create($request->toPacienteDTO(), null, $request->responsables());

        return (new PacienteResource($paciente))->response()->setStatusCode(201);
    }

    public function update(UpdatePacienteRequest $request, Paciente $paciente): PacienteResource
    {
        AlcancePacientes::exigir($request->user(), $paciente);

        return new PacienteResource($this->pacienteService->actualizar($paciente, $request->validated()));
    }

    public function destroy(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $this->pacienteService->softDelete($paciente);

        return response()->json([
            'status' => 'success',
            'message' => 'Paciente dado de baja (borrado logico).',
        ]);
    }

    public function agregarResponsable(Request $request, Paciente $paciente): JsonResponse
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        $datos = $request->validate(StorePacienteRequest::reglasResponsables(''));

        return (new ResponsableResource($this->pacienteService->agregarResponsable($paciente, $datos)))
            ->response()->setStatusCode(201);
    }

    public function actualizarResponsable(Request $request, Paciente $paciente, Responsable $responsable): ResponsableResource
    {
        AlcancePacientes::exigir($request->user(), $paciente);
        abort_unless($responsable->paciente_id === $paciente->id, 404);

        $reglas = collect(StorePacienteRequest::reglasResponsables(''))
            ->map(fn (array $r) => array_map(fn ($x) => $x === 'required' ? 'sometimes' : $x, $r))
            ->all();
        $reglas['activo'] = ['sometimes', 'boolean'];

        return new ResponsableResource($this->pacienteService->actualizarResponsable($responsable, $request->validate($reglas)));
    }
}
