<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sesion del navegador por cookie HttpOnly (el JavaScript nunca ve el token).
 *
 * Si la peticion no trae `Authorization`, toma el token de la cookie. Defensa CSRF: para metodos que
 * modifican datos exige ademas `X-Requested-With`, un encabezado personalizado que un sitio ajeno no puede
 * enviar sin pasar por CORS (y la cookie es SameSite=Lax).
 */
class TokenDesdeCookie
{
    public const COOKIE = 'avanzar_token';

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->cookies->get(self::COOKIE);

        if (! $request->bearerToken() && is_string($token) && $token !== '') {
            $esLectura = in_array($request->method(), ['GET', 'HEAD', 'OPTIONS'], true);

            if ($esLectura || $request->headers->has('X-Requested-With')) {
                $request->headers->set('Authorization', 'Bearer '.$token);
            }
        }

        return $next($request);
    }
}
