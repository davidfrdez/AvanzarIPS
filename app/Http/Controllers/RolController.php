<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\AccionAuditoria;
use App\Models\AuditoriaCambio;
use App\Models\Permiso;
use App\Models\Rol;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Gestion de roles y de su matriz de permisos (ver 07-roles-permisos.md). Los roles no se eliminan. */
class RolController extends Controller
{
    public function index(): JsonResponse
    {
        $roles = Rol::with('permisos:id,vista')->withCount('usuarios')->orderBy('id')->get()
            ->map(fn (Rol $r) => $this->formatear($r));

        return response()->json(['status' => 'success', 'data' => $roles]);
    }

    public function permisos(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => Permiso::orderBy('vista')->get(['id', 'nombre', 'vista', 'descripcion']),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:60', Rule::unique('roles', 'nombre')],
            'permisos' => ['array'],
            'permisos.*' => ['string', Rule::exists('permisos', 'vista')],
        ]);

        $rol = DB::transaction(function () use ($data) {
            $rol = Rol::create(['nombre' => $data['nombre']]);
            $this->asignar($rol, $data['permisos'] ?? [], 'CREAR');

            return $rol;
        });

        return response()->json(['status' => 'success', 'data' => $this->formatear($rol->load('permisos:id,vista'))], 201);
    }

    public function update(Request $request, Rol $rol): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['sometimes', 'string', 'max:60', Rule::unique('roles', 'nombre')->ignore($rol->id)],
            'permisos' => ['sometimes', 'array'],
            'permisos.*' => ['string', Rule::exists('permisos', 'vista')],
        ]);

        if (isset($data['nombre']) && $rol->es_sistema && $data['nombre'] !== $rol->nombre) {
            return $this->rechazar('Los roles de sistema no se pueden renombrar.');
        }

        // Evita dejar la plataforma sin nadie que gestione roles.
        if ($rol->nombre === 'Superadmin' && isset($data['permisos'])
            && ! in_array('roles.gestionar', $data['permisos'], true)) {
            return $this->rechazar('El rol Superadmin debe conservar el permiso roles.gestionar.');
        }

        DB::transaction(function () use ($rol, $data) {
            if (isset($data['nombre'])) {
                $rol->update(['nombre' => $data['nombre']]);
            }
            if (isset($data['permisos'])) {
                $this->asignar($rol, $data['permisos'], 'EDITAR');
            }
        });

        return response()->json(['status' => 'success', 'data' => $this->formatear($rol->fresh()->load('permisos:id,vista'))]);
    }

    /** Sincroniza permisos y audita solo las claves agregadas/quitadas (sin datos personales). */
    private function asignar(Rol $rol, array $claves, string $accion): void
    {
        $ids = Permiso::whereIn('vista', $claves)->pluck('id', 'vista');
        $antes = $rol->permisos()->pluck('vista')->all();
        $rol->permisos()->sync($ids->values()->all());

        $agregados = array_values(array_diff($claves, $antes));
        $quitados = array_values(array_diff($antes, $claves));

        if ($agregados || $quitados || $accion === 'CREAR') {
            AuditoriaCambio::create([
                'usuario_id' => auth()->id(),
                'accion' => $accion === 'CREAR' ? AccionAuditoria::CREAR->value : AccionAuditoria::EDITAR->value,
                'nombre_tabla' => 'roles',
                'registro_id' => $rol->id,
                'detalles' => json_encode(['permisos_agregados' => $agregados, 'permisos_quitados' => $quitados], JSON_UNESCAPED_UNICODE),
                'ip' => request()->ip(),
                'user_agent' => substr((string) request()->userAgent(), 0, 500),
            ]);
        }
    }

    private function formatear(Rol $rol): array
    {
        return [
            'id' => $rol->id,
            'nombre' => $rol->nombre,
            'es_sistema' => (bool) $rol->es_sistema,
            'usuarios' => $rol->usuarios_count ?? null,
            'permisos' => $rol->permisos->pluck('vista')->sort()->values()->all(),
        ];
    }

    private function rechazar(string $mensaje): JsonResponse
    {
        return response()->json(['status' => 'error', 'code' => 'regla_negocio', 'message' => $mensaje], 422);
    }
}
