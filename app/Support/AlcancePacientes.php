<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Paciente;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Alcance por registro de pacientes (R-04, decision 39): un usuario solo ve pacientes de sus sedes asignadas.
 * - Con `pacientes.todas_sedes` no hay filtro.
 * - Sin sedes asignadas no ve ningun paciente (falla cerrado).
 * - Pacientes sin sede (datos heredados) solo los ve quien tiene `pacientes.todas_sedes`.
 * Un paciente fuera del alcance se responde como 404, para no revelar que existe.
 */
final class AlcancePacientes
{
    public const PERMISO_TODAS = 'pacientes.todas_sedes';

    /** @return list<int>|null  null = sin restriccion */
    public static function sedesDe(User $usuario): ?array
    {
        if ($usuario->tienePermiso(self::PERMISO_TODAS)) {
            return null;
        }

        return $usuario->sedes()->pluck('sedes.id')->map(fn ($id) => (int) $id)->all();
    }

    /** Filtra una consulta de pacientes. */
    public static function filtrarPacientes(Builder $consulta, User $usuario): Builder
    {
        $sedes = self::sedesDe($usuario);

        return $sedes === null ? $consulta : $consulta->whereIn($consulta->getModel()->qualifyColumn('sede_id'), $sedes);
    }

    /** Filtra una consulta de cualquier tabla con columna `paciente_id` (formularios, terapias, citas...). */
    public static function filtrarPorPaciente(Builder $consulta, User $usuario, string $columna = 'paciente_id'): Builder
    {
        $sedes = self::sedesDe($usuario);
        if ($sedes === null) {
            return $consulta;
        }

        return $consulta->whereIn($columna, fn (QueryBuilder $q) => $q->select('id')->from('pacientes')->whereIn('sede_id', $sedes));
    }

    public static function puedeVer(User $usuario, Paciente|int $paciente): bool
    {
        $sedes = self::sedesDe($usuario);
        if ($sedes === null) {
            return true;
        }

        $sedeId = $paciente instanceof Paciente
            ? $paciente->sede_id
            : Paciente::withTrashed()->whereKey($paciente)->value('sede_id');

        return $sedeId !== null && in_array((int) $sedeId, $sedes, true);
    }

    /** Aborta con 404 si el paciente no esta en el alcance del usuario. */
    public static function exigir(User $usuario, Paciente|int $paciente): void
    {
        if (! self::puedeVer($usuario, $paciente)) {
            abort(404, 'Paciente no encontrado.');
        }
    }

    /** true si el usuario puede registrar pacientes en esa sede. */
    public static function puedeUsarSede(User $usuario, int $sedeId): bool
    {
        $sedes = self::sedesDe($usuario);

        return $sedes === null || in_array($sedeId, $sedes, true);
    }
}
