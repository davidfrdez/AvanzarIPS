<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\DocumentoIngreso;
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
    private const MODELOS = [
        'sedes' => Sede::class, 'eps' => Eps::class, 'tipos-documento' => TipoDocumento::class,
        'documentos-ingreso' => DocumentoIngreso::class,
    ];

    /** Columnas extra que solo existen en algunos catalogos. */
    private const EXTRAS = ['tipos-documento' => ['es_provisional'], 'documentos-ingreso' => ['orden']];

    /** Catalogos cuyo codigo lo referencian otros registros: obligatorio al crear e inmutable. */
    private const CODIGO_FIJO = ['tipos-documento' => 10, 'documentos-ingreso' => 30];

    public function index(Request $request): JsonResponse
    {
        $consulta = $this->modelo($request)::query();
        $request->route('catalogo') === 'documentos-ingreso' ? $consulta->orderBy('orden') : $consulta->orderBy('nombre');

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

        $catalogo = $request->route('catalogo');
        $esTipoDoc = $catalogo === 'tipos-documento';
        $codigoFijo = self::CODIGO_FIJO[$catalogo] ?? null;

        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255', Rule::unique($tabla, 'nombre')],
            // Si otros registros referencian el codigo (tipos de documento, checklist): obligatorio y corto.
            'codigo' => [$codigoFijo ? 'required' : 'nullable', 'string', 'max:'.($codigoFijo ?? 30), Rule::unique($tabla, 'codigo')],
            'es_provisional' => [$esTipoDoc ? 'sometimes' : 'prohibited', 'boolean'],
            'orden' => [$catalogo === 'documentos-ingreso' ? 'sometimes' : 'prohibited', 'integer', 'min:0', 'max:9999'],
        ]);

        $registro = $clase::create($data + ['activo' => true]);

        return response()->json(['status' => 'success', 'data' => $registro], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $clase = $this->modelo($request);
        $tabla = (new $clase())->getTable();
        $registro = $clase::findOrFail($id);

        $catalogo = $request->route('catalogo');
        $esTipoDoc = $catalogo === 'tipos-documento';

        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:255', Rule::unique($tabla, 'nombre')->ignore($id)],
            // Un codigo referenciado por otros registros no se cambia.
            'codigo' => isset(self::CODIGO_FIJO[$catalogo]) ? ['prohibited'] : ['sometimes', 'nullable', 'string', 'max:30', Rule::unique($tabla, 'codigo')->ignore($id)],
            'es_provisional' => [$esTipoDoc ? 'sometimes' : 'prohibited', 'boolean'],
            'orden' => [$catalogo === 'documentos-ingreso' ? 'sometimes' : 'prohibited', 'integer', 'min:0', 'max:9999'],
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
