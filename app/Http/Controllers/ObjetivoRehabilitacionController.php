<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ObjetivoRehabilitacion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Catalogo de objetivos de rehabilitacion (REH-02/03/05). No depende del diagnostico ni del paciente.
 * Crear, editar, reordenar (`orden`), reasignar de area y desactivar; nunca borrar.
 * La carga inicial es por comando (`catalogos:importar-objetivos`, decision 47).
 */
class ObjetivoRehabilitacionController extends Controller
{
    private const PATRON_CODIGO = '/^\d+(\.\d+){0,5}$/';

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'area_id' => ['sometimes', 'integer'],
            'buscar' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:1000'],
        ]);

        $consulta = ObjetivoRehabilitacion::query()->with('area:id,codigo,nombre')->orderBy('area_id')->orderBy('orden')->orderBy('id');

        if ($request->filled('area_id')) {
            $consulta->where('area_id', $request->integer('area_id'));
        }
        if (! $request->boolean('todos')) {
            $consulta->where('activo', true);
        }
        if ($request->filled('buscar')) {
            $texto = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], trim((string) $request->input('buscar')));
            $consulta->where(fn ($q) => $q->where('codigo', 'like', "{$texto}%")->orWhere('descripcion', 'like', "%{$texto}%"));
        }

        $pagina = $consulta->paginate($request->integer('per_page', 100));

        return response()->json(['status' => 'success', 'data' => $pagina->items(), 'meta' => [
            'total' => $pagina->total(), 'pagina' => $pagina->currentPage(), 'ultima_pagina' => $pagina->lastPage(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'area_id' => ['required', 'integer', Rule::exists('areas_intervencion', 'id')->where('activo', true)],
            'codigo' => ['required', 'string', 'max:30', 'regex:'.self::PATRON_CODIGO,
                Rule::unique('objetivos_rehabilitacion', 'codigo')->where('area_id', $request->integer('area_id'))],
            'descripcion' => ['required', 'string', 'max:2000'],
            'marca' => ['sometimes', 'nullable', 'string', 'max:5'],
            'orden' => ['sometimes', 'integer', 'min:0', 'max:999999'],
        ]);

        $data['orden'] ??= ((int) ObjetivoRehabilitacion::where('area_id', $data['area_id'])->max('orden')) + 10;
        $objetivo = ObjetivoRehabilitacion::create($data + ['activo' => true]);

        return response()->json(['status' => 'success', 'data' => $objetivo->refresh()->load('area:id,codigo,nombre')], 201);
    }

    public function update(Request $request, ObjetivoRehabilitacion $objetivo): JsonResponse
    {
        $areaDestino = $request->filled('area_id') ? $request->integer('area_id') : $objetivo->area_id;

        $data = $request->validate([
            'area_id' => ['sometimes', 'integer', Rule::exists('areas_intervencion', 'id')->where('activo', true)],
            'codigo' => ['sometimes', 'string', 'max:30', 'regex:'.self::PATRON_CODIGO],
            'descripcion' => ['sometimes', 'string', 'max:2000'],
            'marca' => ['sometimes', 'nullable', 'string', 'max:5'],
            'orden' => ['sometimes', 'integer', 'min:0', 'max:999999'],
            'activo' => ['sometimes', 'boolean'],
        ]);

        // Al reasignar de area o cambiar el codigo, la pareja (area, codigo) sigue siendo unica.
        $repetido = ObjetivoRehabilitacion::where('area_id', $areaDestino)
            ->where('codigo', $data['codigo'] ?? $objetivo->codigo)->whereKeyNot($objetivo->id)->exists();
        if ($repetido) {
            throw ValidationException::withMessages(['codigo' => 'Ya existe un objetivo con ese codigo en el area de destino.']);
        }

        $objetivo->update($data);

        return response()->json(['status' => 'success', 'data' => $objetivo->refresh()->load('area:id,codigo,nombre')]);
    }
}
