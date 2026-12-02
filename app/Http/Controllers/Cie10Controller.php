<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Cie10;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Busqueda en el catalogo CIE-10 (solo lectura; los datos se cargan con `catalogos:importar-cie10`). */
class Cie10Controller extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'sexo' => ['nullable', 'in:M,F'],
            'edad' => ['nullable', 'integer', 'min:0', 'max:150'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $buscar = trim((string) ($filtros['buscar'] ?? ''));

        $pagina = Cie10::query()
            ->where('activo', true)
            ->when($buscar !== '', function ($q) use ($buscar) {
                $q->where(fn ($w) => $w->where('codigo', 'like', strtoupper($buscar).'%')
                    ->orWhere('descripcion', 'like', '%'.$buscar.'%'));
            })
            // Restricciones del catalogo: si se informan sexo/edad, se excluyen diagnosticos que no aplican.
            ->when($filtros['sexo'] ?? null, fn ($q, $s) => $q->where(fn ($w) => $w->whereNull('sexo_aplica')->orWhere('sexo_aplica', $s)))
            ->when(isset($filtros['edad']), fn ($q) => $q
                ->where(fn ($w) => $w->whereNull('edad_minima')->orWhere('edad_minima', '<=', $filtros['edad']))
                ->where(fn ($w) => $w->whereNull('edad_maxima')->orWhere('edad_maxima', '>=', $filtros['edad'])))
            ->orderBy('codigo')
            ->paginate((int) ($filtros['por_pagina'] ?? 20), ['id', 'codigo', 'descripcion', 'sexo_aplica', 'edad_minima', 'edad_maxima']);

        return response()->json(['status' => 'success'] + $pagina->toArray());
    }
}
