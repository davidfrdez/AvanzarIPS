<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso: ->middleware('permiso:clave1,clave2') — basta con tener UNO de los permisos. */
class RequierePermiso
{
    public function handle(Request $request, Closure $next, string ...$permisos): Response
    {
        $usuario = $request->user();

        foreach ($permisos as $permiso) {
            if ($usuario?->tienePermiso($permiso)) {
                return $next($request);
            }
        }

        return response()->json([
            'status' => 'error',
            'code' => 'forbidden',
            'message' => 'No tienes permiso para realizar esta acción.',
        ], 403);
    }
}
