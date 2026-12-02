<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Mientras el usuario deba cambiar su clave (p. ej. Super Admin inicial), solo puede
// usar las rutas de autenticacion. Se aplica en el grupo protegido.
class ForcePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->debe_cambiar_clave) {
            return response()->json([
                'status' => 'error',
                'code' => 'password_change_required',
                'message' => 'Debes cambiar tu contraseña antes de continuar.',
            ], 403);
        }

        return $next($request);
    }
}
