<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ParametroHistorial;
use App\Support\CatalogoParametros;
use App\Support\Parametros;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/** Parametros del sistema editables sin despliegue (ADM-07). Cada cambio queda en historial. */
class ParametroController extends Controller
{
    public function index(): JsonResponse
    {
        $data = [];
        foreach (CatalogoParametros::DEFINICION as $clave => $def) {
            $data[] = [
                'clave' => $clave,
                'valor' => Parametros::int($clave),
                'defecto' => $def['defecto'],
                'min' => $def['min'],
                'max' => $def['max'],
                'grupo' => $def['grupo'],
                'descripcion' => $def['descripcion'],
            ];
        }

        return response()->json(['status' => 'success', 'data' => $data]);
    }

    public function update(Request $request, string $clave): JsonResponse
    {
        if (! isset(CatalogoParametros::DEFINICION[$clave])) {
            return response()->json(['status' => 'error', 'code' => 'no_encontrado', 'message' => 'Parámetro no existe.'], 404);
        }

        $data = $request->validate(['valor' => ['required', 'integer']]);

        try {
            Parametros::establecer($clave, (int) $data['valor'], $request->user()->id);
        } catch (InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'code' => 'valor_invalido', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => ['clave' => $clave, 'valor' => Parametros::int($clave)]]);
    }

    public function historial(string $clave): JsonResponse
    {
        $filas = ParametroHistorial::where('clave', $clave)->latest('id')->limit(100)
            ->get(['clave', 'valor_anterior', 'valor_nuevo', 'usuario_id', 'created_at']);

        return response()->json(['status' => 'success', 'data' => $filas]);
    }
}
