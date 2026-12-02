<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\PlantillaEvolucion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Plantillas de texto de evolucion con campos {{campo}} (EVO-03). El texto lo redacta la institucion. */
class PlantillaEvolucionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'area_id' => ['sometimes', 'integer'], 'objetivo_id' => ['sometimes', 'integer'], 'todas' => ['sometimes', 'boolean'],
        ]);

        $lista = PlantillaEvolucion::query()
            ->when(! ($datos['todas'] ?? false), fn ($q) => $q->where('activo', true))
            // Por area: las del area y las generales. Por objetivo: las del objetivo, las de su area y las generales.
            ->when(isset($datos['area_id']), fn ($q) => $q->where(fn ($w) => $w->where('area_id', $datos['area_id'])->orWhereNull('area_id')))
            ->when(isset($datos['objetivo_id']), fn ($q) => $q->where(fn ($w) => $w->where('objetivo_id', $datos['objetivo_id'])->orWhereNull('objetivo_id')))
            ->orderBy('nombre')->get();

        return response()->json(['data' => $lista->map(fn (PlantillaEvolucion $p) => $p->toArray() + ['campos' => $p->campos()])]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate($this->reglas(true));
        $plantilla = PlantillaEvolucion::create($datos + ['created_by' => $request->user()->id]);

        return response()->json(['data' => $plantilla->refresh()->toArray() + ['campos' => $plantilla->campos()]], 201);
    }

    public function update(Request $request, PlantillaEvolucion $plantilla): JsonResponse
    {
        $plantilla->update($request->validate($this->reglas(false)));

        return response()->json(['data' => $plantilla->refresh()->toArray() + ['campos' => $plantilla->campos()]]);
    }

    /** @return array<string, list<mixed>> */
    private function reglas(bool $crear): array
    {
        $req = $crear ? 'required' : 'sometimes';

        return [
            'area_id' => ['sometimes', 'nullable', 'integer', Rule::exists('areas_intervencion', 'id')],
            'objetivo_id' => ['sometimes', 'nullable', 'integer', Rule::exists('objetivos_rehabilitacion', 'id')],
            'nombre' => [$req, 'string', 'max:120'],
            'texto' => [$req, 'string', 'max:5000'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }
}
