<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreObjetivoRequest;
use App\Http\Requests\UpdateObjetivoRequest;
use App\Http\Resources\ObjetivoResource;
use App\Models\Objetivo;
use App\Services\ArbolClinicoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use RuntimeException;

class ObjetivoController extends Controller
{
    public function __construct(
        protected readonly ArbolClinicoService $arbol
    ) {
    }

    /**
     * Listar objetivos.
     *
     * Query params:
     *   ?especialidad_id=N → solo objetivos de esa especialidad.
     *                        Sin el parámetro devuelve todos (uso admin).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $especialidadId = $request->query('especialidad_id') !== null
            ? (int) $request->query('especialidad_id')
            : null;

        return ObjetivoResource::collection(
            $this->arbol->arbolCompleto($especialidadId)
        );
    }

    public function show(Objetivo $objetivo): ObjetivoResource
    {
        return new ObjetivoResource($objetivo->load('actividades.respuestas'));
    }

    public function store(StoreObjetivoRequest $request): JsonResponse
    {
        $objetivo = $this->arbol->crearObjetivo($request->validated());

        return (new ObjetivoResource($objetivo))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateObjetivoRequest $request, Objetivo $objetivo): ObjetivoResource
    {
        return new ObjetivoResource(
            $this->arbol->actualizarObjetivo($objetivo, $request->validated())
        );
    }

    public function destroy(Objetivo $objetivo): JsonResponse
    {
        try {
            $this->arbol->eliminarObjetivo($objetivo);
        } catch (RuntimeException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 409);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Objetivo eliminado correctamente.',
        ]);
    }
}
