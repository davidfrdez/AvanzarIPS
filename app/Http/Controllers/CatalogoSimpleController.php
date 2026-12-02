<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Eps;
use App\Models\Sede;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Catalogos simples (sedes, EPS). Nunca se borran: se desactivan (activo=false).
 * El catalogo se elige con el default de ruta `catalogo`.
 */
class CatalogoSimpleController extends Controller
{
    private const MODELOS = ['sedes' => Sede::class, 'eps' => Eps::class];

    public function index(Request $request): JsonResponse
    {
        $consulta = $this->modelo($request)::query()->orderBy('nombre');

        // Por defecto solo activos (para formularios); ?todos=1 incluye inactivos.
        if (! $request->boolean('todos')) {
            $consulta->where('activo', true);
        }

        return response()->json(['status' => 'success', 'data' => $consulta->get(['id', 'nombre', 'codigo', 'activo'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $clase = $this->modelo($request);
        $tabla = (new $clase())->getTable();

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255', Rule::unique($tabla, 'nombre')],
            'codigo' => ['nullable', 'string', 'max:30', Rule::unique($tabla, 'codigo')],
        ]);

        $registro = $clase::create($data + ['activo' => true]);

        return response()->json(['status' => 'success', 'data' => $registro], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $clase = $this->modelo($request);
        $tabla = (new $clase())->getTable();
        $registro = $clase::findOrFail($id);

        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:255', Rule::unique($tabla, 'nombre')->ignore($id)],
            'codigo' => ['sometimes', 'nullable', 'string', 'max:30', Rule::unique($tabla, 'codigo')->ignore($id)],
            'activo' => ['sometimes', 'boolean'],
        ]);

        $registro->update($data);

        return response()->json(['status' => 'success', 'data' => $registro->refresh()]);
    }

    /** @return class-string<Model> */
    private function modelo(Request $request): string
    {
        return self::MODELOS[$request->route('catalogo')] ?? abort(404);
    }
}
