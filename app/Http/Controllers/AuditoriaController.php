<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditoriaCambio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Consulta de auditoria: solo lectura, paginada y con filtros. El detalle no contiene datos personales. */
class AuditoriaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filtros = $request->validate([
            'usuario_id' => ['nullable', 'integer'],
            'accion' => ['nullable', 'string', 'max:40'],
            'recurso' => ['nullable', 'string', 'max:100'],
            'registro_id' => ['nullable', 'integer'],
            'paciente_id' => ['nullable', 'integer'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $pagina = AuditoriaCambio::query()
            ->with('usuario:id,nombre,rol_id')
            ->when($filtros['usuario_id'] ?? null, fn ($q, $v) => $q->where('usuario_id', $v))
            ->when($filtros['accion'] ?? null, fn ($q, $v) => $q->where('accion', $v))
            ->when($filtros['recurso'] ?? null, fn ($q, $v) => $q->where('nombre_tabla', $v))
            ->when($filtros['registro_id'] ?? null, fn ($q, $v) => $q->where('registro_id', $v))
            ->when($filtros['paciente_id'] ?? null, fn ($q, $v) => $q->where('paciente_id', $v))
            ->when($filtros['desde'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($filtros['hasta'] ?? null, fn ($q, $v) => $q->where('created_at', '<=', $v.' 23:59:59'))
            ->orderByDesc('id')
            ->paginate((int) ($filtros['por_pagina'] ?? 50));

        $pagina->getCollection()->transform(fn (AuditoriaCambio $a) => [
            'id' => $a->id,
            'fecha' => optional($a->created_at)->toIso8601String(),
            'usuario' => $a->usuario ? ['id' => $a->usuario->id, 'nombre' => $a->usuario->nombre] : null,
            'accion' => $a->accion,
            'recurso' => $a->nombre_tabla,
            'registro_id' => $a->registro_id,
            'paciente_id' => $a->paciente_id,
            'ip' => $a->ip,
            'detalles' => json_decode((string) $a->detalles, true) ?? $a->detalles,
        ]);

        return response()->json(['status' => 'success'] + $pagina->toArray());
    }
}
