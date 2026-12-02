<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UserController extends Controller
{
    public function __construct(
        protected readonly UserService $userService
    ) {
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $user = $this->userService->createUser($request->validated(), $request->user());

        return (new UserResource($user->load(['rol', 'especialidad', 'sedes'])))
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): UserResource
    {
        $updated = $this->userService->updateUser($user, $request->validated(), $request->user());

        return new UserResource($updated->load(['rol', 'especialidad', 'sedes']));
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->userService->softDelete($user, $request->user());

        return response()->json([
            'status' => 'success',
            'message' => 'Usuario eliminado (soft delete) y desactivado correctamente.',
        ]);
    }

    public function desactivar(Request $request, User $user): UserResource
    {
        return new UserResource(
            $this->userService->desactivar($user, $request->user())->load(['rol', 'especialidad', 'sedes'])
        );
    }

    public function activar(Request $request, User $user): UserResource
    {
        return new UserResource(
            $this->userService->activar($user, $request->user())->load(['rol', 'especialidad', 'sedes'])
        );
    }

    public function show(User $user): UserResource
    {
        return new UserResource($user->load(['rol.permisos', 'especialidad', 'sedes']));
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        return UserResource::collection(
            $this->userService->listar([
                'buscar' => $request->query('buscar'),
                'rol_id' => $request->query('rol_id'),
                'sede_id' => $request->query('sede_id'),
                'activo' => $request->has('activo') ? $request->boolean('activo') : null,
            ], (int) $request->query('por_pagina', 50))
        );
    }

    public function medicos(): AnonymousResourceCollection
    {
        return UserResource::collection(
            $this->userService->getMedicos()
        );
    }

    public function roles(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->userService->getRoles(),
        ]);
    }

    public function especialidades(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->userService->getEspecialidades(),
        ]);
    }
}
