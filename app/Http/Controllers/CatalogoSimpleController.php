<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Eps;
use App\Models\Sede;
use App\Models\TipoDocumento;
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
    private const MODELOS = ['sedes' => Sede::class, 'eps' => Eps::class, 'tipos-documento' => TipoDocumento::class];

    /** Columnas extra que solo existen en algunos catalogos. */
    private const EXTRAS = ['tipos-documento' => ['es_provisional']];

    public function index(Request $request): JsonResponse
    {
        $consulta = $this->modelo($request)::query()->orderBy('nombre');

        // Por defecto solo activos (para formularios); ?todos=1 incluye inactivos.
        if (! $request->boolean('todos')) {
            $consulta->where('activo', true);
        }

        $columnas = array_merge(['id', 'nombre', 'codigo', 'activo'], self::EXTRAS[$request->route('catalogo')] ?? []);

        return response()->json(['status' => 'success', 'data' => $consulta->get($columnas)]);
    }

    public function store(Request $request): JsonResponse
    {
        $clase = $this->modelo($request);
        $tabla = (new $clase())->getTable();

        $esTipoDoc = $request->route('catalogo') === 'tipos-documento';

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255', Rule::unique($tabla, 'nombre')],
            // En tipos de documento el codigo es la clave que usan los pacientes: obligatorio y corto.
            'codigo' => [$esTipoDoc ? 'required' : 'nullable', 'string', $esTipoDoc ? 'max:10' : 'max:30', Rule::unique($tabla, 'codigo')],
            'es_provisional' => [$esTipoDoc ? 'sometimes' : 'prohibited', 'boolean'],
        ]);

        $registro = $clase::create($data + ['activo' => true]);

        return response()->json(['status' => 'success', 'data' => $registro], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $clase = $this->modelo($request);
        $tabla = (new $clase())->getTable();
        $registro = $clase::findOrFail($id);

        $esTipoDoc = $request->route('catalogo') === 'tipos-documento';

        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:255', Rule::unique($tabla, 'nombre')->ignore($id)],
            // El codigo de un tipo de documento no se cambia: los pacientes lo referencian.
            'codigo' => $esTipoDoc ? ['prohibited'] : ['sometimes', 'nullable', 'string', 'max:30', Rule::unique($tabla, 'codigo')->ignore($id)],
            'es_provisional' => [$esTipoDoc ? 'sometimes' : 'prohibited', 'boolean'],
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
