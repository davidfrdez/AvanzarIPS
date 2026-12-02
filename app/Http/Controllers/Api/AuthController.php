<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Http\Middleware\TokenDesdeCookie;
use App\Services\AuthService;
use App\Support\Parametros;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Cookie;

class AuthController extends Controller
{
    public function __construct(
        protected AuthService $authService
    ) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->authService->login($request->validated());

        $data = [
            'user' => new UserResource($result['user']),
            'debe_cambiar_clave' => $result['debe_cambiar_clave'],
        ];

        if (config('seguridad.token_en_respuesta')) {
            $data['token'] = $result['token'];
        }

        $minutos = Parametros::int('seguridad.token_expira_minutos');

        return response()->json([
            'status' => 'success',
            'message' => 'Ingreso exitoso',
            'data' => $data,
        ])->withCookie(new Cookie(
            TokenDesdeCookie::COOKIE, $result['token'], now()->addMinutes($minutos),
            '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX,
        ));
    }

    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Sesión cerrada exitosamente',
        ])->withCookie(new Cookie(
            TokenDesdeCookie::COOKIE, '', 1, '/', null, $request->isSecure(), true, false, Cookie::SAMESITE_LAX,
        ));
    }

    /** Usuario autenticado con su rol y permisos efectivos (para que el frontend arme menu y guards). */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user()->load('rol.permisos', 'especialidad');

        return response()->json([
            'status' => 'success',
            'data' => [
                'user' => new UserResource($user),
                'permisos' => $user->permisosEfectivos(),
                'debe_cambiar_clave' => (bool) $user->debe_cambiar_clave,
            ],
        ]);
    }

    public function cambiarPassword(ChangePasswordRequest $request): JsonResponse
    {
        $this->authService->cambiarPassword($request->user(), $request->validated('password'));

        return response()->json([
            'status' => 'success',
            'message' => 'Contraseña actualizada con éxito',
        ]);
    }
}
