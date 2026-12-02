<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AreaIntervencion;
use App\Models\CanalAprendizaje;
use App\Models\Consultorio;
use App\Models\ModalidadHoras;
use App\Models\NivelFuncionalidad;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Catalogos de rehabilitacion de 4b.1: areas, canales, funcionalidad, modalidades de horas y consultorios.
 * Lectura para formularios (cualquier usuario autenticado); escritura con el permiso que declare la ruta.
 * Nunca se borran: se desactivan con `activo`. El catalogo se elige con el default de ruta `catalogo`.
 */
class CatalogoRehabilitacionController extends Controller
{
    /** @var array<string, class-string<Model>> */
    private const MODELOS = [
        'areas-intervencion' => AreaIntervencion::class,
        'canales-aprendizaje' => CanalAprendizaje::class,
        'niveles-funcionalidad' => NivelFuncionalidad::class,
        'modalidades-horas' => ModalidadHoras::class,
        'consultorios' => Consultorio::class,
    ];

    private const ORDEN = [
        'modalidades-horas' => 'horas_mes',
        'consultorios' => 'nombre',
    ];

    public function index(Request $request): JsonResponse
    {
        $catalogo = (string) $request->route('catalogo');
        $request->validate(['sede_id' => ['sometimes', 'integer']]);

        $consulta = $this->modelo($catalogo)::query()->orderBy(self::ORDEN[$catalogo] ?? 'orden')->orderBy('id');
        if (! $request->boolean('todos')) {
            $consulta->where('activo', true);
        }
        if ($catalogo === 'consultorios' && $request->filled('sede_id')) {
            $consulta->where('sede_id', $request->integer('sede_id'));
        }

        return response()->json(['status' => 'success', 'data' => $consulta->get()]);
    }

    public function store(Request $request): JsonResponse
    {
        $catalogo = (string) $request->route('catalogo');
        $clase = $this->modelo($catalogo);
        $data = $request->validate($this->reglas($catalogo, $request, null));

        $registro = $clase::create($data + ['activo' => true]);

        return response()->json(['status' => 'success', 'data' => $registro->refresh()], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $catalogo = (string) $request->route('catalogo');
        $registro = $this->modelo($catalogo)::findOrFail($id);
        $data = $request->validate($this->reglas($catalogo, $request, $registro));

        $registro->update($data);

        return response()->json(['status' => 'success', 'data' => $registro->refresh()]);
    }

    /** @return array<string, mixed> */
    private function reglas(string $catalogo, Request $request, ?Model $registro): array
    {
        $crear = $registro === null;
        $req = $crear ? 'required' : 'sometimes';
        $id = $registro?->getKey();

        $reglas = match ($catalogo) {
            // El codigo identifica la hoja de F2 en la importacion: obligatorio al crear e inmutable.
            'areas-intervencion' => [
                'codigo' => $crear ? ['required', 'string', 'max:30', 'regex:/^[A-Z0-9_]+$/', Rule::unique('areas_intervencion', 'codigo')] : ['prohibited'],
                'nombre' => [$req, 'string', 'max:255', Rule::unique('areas_intervencion', 'nombre')->ignore($id)],
                'orden' => ['sometimes', 'integer', 'min:0', 'max:99999'],
            ],
            'canales-aprendizaje' => [
                'nombre' => [$req, 'string', 'max:255', Rule::unique('canales_aprendizaje', 'nombre')->ignore($id)],
                'descripcion' => ['sometimes', 'nullable', 'string', 'max:2000'],
                'orden' => ['sometimes', 'integer', 'min:0', 'max:99999'],
            ],
            'niveles-funcionalidad' => [
                'nombre' => [$req, 'string', 'max:255', Rule::unique('niveles_funcionalidad', 'nombre')->ignore($id)],
                'orden' => ['sometimes', 'integer', 'min:0', 'max:99999'],
            ],
            // Las horas son la identidad de la modalidad: no cambian; una modalidad distinta es un registro nuevo.
            'modalidades-horas' => [
                'horas_mes' => $crear ? ['required', 'integer', 'min:1', 'max:300', Rule::unique('modalidades_horas', 'horas_mes')] : ['prohibited'],
                'nombre' => [$req, 'string', 'max:255'],
            ],
            'consultorios' => [
                'sede_id' => $crear ? ['required', 'integer', Rule::exists('sedes', 'id')->where('activo', true)] : ['prohibited'],
                'nombre' => [$req, 'string', 'max:255', Rule::unique('consultorios', 'nombre')
                    ->where('sede_id', $crear ? $request->integer('sede_id') : $registro->getAttribute('sede_id'))->ignore($id)],
                'capacidad_maxima' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:20'],
            ],
        };

        return $crear ? $reglas : $reglas + ['activo' => ['sometimes', 'boolean']];
    }

    /** @return class-string<Model> */
    private function modelo(string $catalogo): string
    {
        return self::MODELOS[$catalogo] ?? abort(404);
    }
}
