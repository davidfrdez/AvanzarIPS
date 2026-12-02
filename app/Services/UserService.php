<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ReglaNegocioException;
use App\Models\Especialidad;
use App\Models\Rol;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

final class UserService
{
    /**
     * @param  array<string, mixed>  $data
     * @throws Throwable
     */
    public function createUser(array $data, ?User $actor = null): User
    {
        $this->exigirNoRolPortal(Rol::findOrFail((int) $data['rol_id']));
        $this->exigirNoEscalar($actor, Rol::findOrFail((int) $data['rol_id']));

        return DB::transaction(function () use ($data): User {
            $user = User::create([
                'nombre' => (string) $data['nombre'],
                'correo' => (string) $data['correo'],
                'rol_id' => (int) $data['rol_id'],
                'especialidad_id' => isset($data['especialidad_id']) ? (int) $data['especialidad_id'] : null,
                'documento_identidad' => $data['documento_identidad'] ?? null,
                'profesion' => $data['profesion'] ?? null,
                'password' => (string) $data['password'], // cast 'hashed'
                'esta_activo' => true,
            ]);

            // Clave inicial asignada por un administrador: el usuario debe cambiarla al ingresar.
            User::whereKey($user->id)->update(['debe_cambiar_clave' => true]);

            if (isset($data['sedes'])) {
                $user->sedes()->sync($data['sedes']);
            }

            return $user->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @throws Throwable
     */
    public function updateUser(User $user, array $data, ?User $actor = null): User
    {
        $this->exigirNoEscalar($actor, $user->loadMissing('rol')->rol, 'modificar a');

        if (isset($data['rol_id']) && (int) $data['rol_id'] !== $user->rol_id) {
            $this->exigirNoRolPortal($user->rol);
            $this->exigirNoRolPortal(Rol::findOrFail((int) $data['rol_id']));
            $this->exigirNoEscalar($actor, Rol::findOrFail((int) $data['rol_id']));
            $this->exigirNoUltimoGestor($user, 'cambiar el rol de');
            $this->exigirNoSiMismo($user, $actor, 'cambiar el rol de');
        }

        return DB::transaction(function () use ($user, $data): User {
            $payload = array_filter([
                'nombre' => $data['nombre'] ?? null,
                'correo' => $data['correo'] ?? null,
                'rol_id' => isset($data['rol_id']) ? (int) $data['rol_id'] : null,
                'especialidad_id' => array_key_exists('especialidad_id', $data)
                    ? ($data['especialidad_id'] !== null ? (int) $data['especialidad_id'] : null)
                    : null,
            ], static fn ($v): bool => $v !== null);

            // Datos del sello: se pueden fijar o vaciar explicitamente.
            foreach (['documento_identidad', 'profesion'] as $campo) {
                if (array_key_exists($campo, $data)) {
                    $payload[$campo] = $data[$campo];
                }
            }

            if (! empty($data['password'])) {
                $payload['password'] = (string) $data['password']; // cast 'hashed'
            }

            $user->update($payload);

            if (! empty($data['password'])) {
                // Clave fijada por un administrador: obliga a cambiarla y cierra sesiones abiertas.
                User::whereKey($user->id)->update(['debe_cambiar_clave' => true]);
                $user->tokens()->delete();
            }

            if (array_key_exists('sedes', $data)) {
                $user->sedes()->sync($data['sedes'] ?? []);
            }

            return $user->refresh();
        });
    }

    public function desactivar(User $user, ?User $actor = null): User
    {
        $this->exigirNoEscalar($actor, $user->loadMissing('rol')->rol, 'desactivar a');
        $this->exigirNoUltimoGestor($user, 'desactivar a');
        $this->exigirNoSiMismo($user, $actor, 'desactivar');

        $user->update(['esta_activo' => false]);
        $user->tokens()->delete();

        return $user->refresh();
    }

    public function activar(User $user, ?User $actor = null): User
    {
        $this->exigirNoEscalar($actor, $user->loadMissing('rol')->rol, 'activar a');

        $user->update(['esta_activo' => true]);

        return $user->refresh();
    }

    public function softDelete(User $user, ?User $actor = null): bool
    {
        $this->exigirNoEscalar($actor, $user->loadMissing('rol')->rol, 'eliminar a');
        $this->exigirNoUltimoGestor($user, 'eliminar a');
        $this->exigirNoSiMismo($user, $actor, 'eliminar');

        $user->update(['esta_activo' => false]);
        $user->tokens()->delete();

        return (bool) $user->delete();
    }

    /** @return Collection<int, Rol> */
    public function getRoles(): Collection
    {
        return Rol::query()->select(['id', 'nombre'])->orderBy('nombre')->get();
    }

    /** @return Collection<int, Especialidad> */
    public function getEspecialidades(): Collection
    {
        return Especialidad::query()->select(['id', 'nombre'])->orderBy('nombre')->get();
    }

    /**
     * Listado paginado con filtros: buscar (nombre/correo), rol_id, activo, sede_id.
     *
     * @param  array<string, mixed>  $filtros
     */
    public function listar(array $filtros = [], int $porPagina = 50): LengthAwarePaginator
    {
        return User::query()
            ->with(['rol', 'especialidad', 'sedes'])
            ->when($filtros['buscar'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w
                ->where('nombre', 'like', "%{$t}%")->orWhere('correo', 'like', "%{$t}%")))
            ->when($filtros['rol_id'] ?? null, fn ($q, $v) => $q->where('rol_id', $v))
            ->when(array_key_exists('activo', $filtros) && $filtros['activo'] !== null,
                fn ($q) => $q->where('esta_activo', (bool) $filtros['activo']))
            ->when($filtros['sede_id'] ?? null, fn ($q, $v) => $q->whereHas('sedes', fn ($s) => $s->where('sedes.id', $v)))
            ->orderBy('nombre')
            ->paginate(max(1, min($porPagina, 100)));
    }

    /** @return Collection<int, User> */
    public function getMedicos(): Collection
    {
        return User::query()
            ->with(['rol', 'especialidad'])
            ->where('esta_activo', true)
            ->where(function ($q): void {
                $q->whereNotNull('especialidad_id')
                  ->orWhereHas('rol', static function ($r): void {
                      $r->where('nombre', 'LIKE', '%médic%')
                        ->orWhere('nombre', 'LIKE', '%medic%')
                        ->orWhere('nombre', 'LIKE', '%especialista%')
                        ->orWhere('nombre', 'LIKE', '%profesional%');
                  });
            })
            ->orderBy('nombre')
            ->get();
    }

    // ----------------------------------------------------------------
    // Reglas de proteccion
    // ----------------------------------------------------------------

    /**
     * Permisos "administrativos" (seguridad, usuarios, catalogos, auditoria): quien administra usuarios
     * solo puede asignar o tocar roles cuyos permisos administrativos ya posee (evita escalar privilegios,
     * p. ej. un Administrador creando un Superadmin). Los permisos clinicos no entran en esta regla.
     */
    private const PREFIJOS_ADMIN = ['usuarios.', 'roles.', 'parametros.', 'catalogos.', 'auditoria.', 'especialidades.'];

    private function exigirNoEscalar(?User $actor, ?Rol $rolObjetivo, string $verbo = 'asignar el rol a'): void
    {
        if ($actor === null || $rolObjetivo === null) {
            return;
        }

        $administrativos = $rolObjetivo->permisos()->pluck('vista')
            ->filter(fn (string $p) => collect(self::PREFIJOS_ADMIN)->contains(fn ($pre) => str_starts_with($p, $pre)));

        $faltantes = $administrativos->diff($actor->permisosEfectivos());

        if ($faltantes->isNotEmpty()) {
            throw new ReglaNegocioException(
                "No puedes {$verbo} un usuario con el rol «{$rolObjetivo->nombre}»: incluye permisos administrativos que tú no tienes.",
                403
            );
        }
    }

    /** Siempre debe quedar al menos un usuario activo capaz de gestionar roles. */
    private function exigirNoUltimoGestor(User $user, string $verbo): void
    {
        if (! $user->esta_activo || ! $user->tienePermiso('roles.gestionar')) {
            return;
        }

        $otros = User::query()
            ->where('id', '!=', $user->id)
            ->where('esta_activo', true)
            ->where(fn ($q) => $q->whereNull('acceso_expira_at')->orWhere('acceso_expira_at', '>', now()))
            ->whereHas('rol.permisos', fn ($p) => $p->where('vista', 'roles.gestionar'))
            ->exists();

        if (! $otros) {
            throw new ReglaNegocioException(
                "No puedes {$verbo} el último usuario activo que puede gestionar roles; la plataforma quedaría sin administración.",
                422
            );
        }
    }

    /** El rol Portal (externo) solo se asigna por invitacion desde la ficha del paciente, nunca desde Usuarios. */
    private function exigirNoRolPortal(?Rol $rol): void
    {
        if ($rol !== null && $rol->nombre === \App\Support\CatalogoPermisos::ROL_PORTAL) {
            throw new ReglaNegocioException('El rol Portal no se asigna ni se cambia desde Usuarios: se gestiona con la invitación al portal desde la ficha del paciente.', 422);
        }
    }

    private function exigirNoSiMismo(User $user, ?User $actor, string $verbo): void
    {
        if ($actor !== null && $actor->id === $user->id) {
            throw new ReglaNegocioException("No puedes {$verbo} tu propia cuenta.", 422);
        }
    }
}
