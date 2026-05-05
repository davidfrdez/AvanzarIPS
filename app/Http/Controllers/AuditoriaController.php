<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaCambio;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class AuditoriaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null || ! $user->tienePermiso('auditoria.ver')) {
            return response()->json(['message' => 'This action is unauthorized.'], 403);
        }

        $auditorias = AuditoriaCambio::with('usuario')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['status' => 'success', 'data' => $auditorias]);
    }
}
