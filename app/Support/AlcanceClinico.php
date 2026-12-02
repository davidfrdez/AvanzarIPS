<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Asignacion;
use App\Models\HcDocumento;
use App\Models\Paciente;
use App\Models\Programa;
use App\Models\User;

/**
 * Alcance clinico de rehabilitacion (decision 48, A6): el profesional ve los pacientes asignados hoy o con un
 * programa a su cargo, siempre dentro de sus sedes. Se aplica a programa, agenda propia y evolucion.
 * - "Profesional" = quien registra evoluciones y no asigna agenda (Coordinador y Admision siguen por sede).
 * - "A su cargo" = asignado hoy a una sesion del paciente, autor de un programa del paciente o autor de una
 *   valoracion inicial por area del paciente (la valoracion precede al programa).
 * Fuera del alcance responde 404, como AlcancePacientes.
 */
final class AlcanceClinico
{
    public static function esProfesional(User $usuario): bool
    {
        return $usuario->tienePermiso('evoluciones.registrar') && ! $usuario->tienePermiso('agenda.asignar');
    }

    public static function aCargo(User $usuario, int $pacienteId): bool
    {
        $hoy = now()->toDateString();

        return Asignacion::where('profesional_id', $usuario->id)
            ->whereHas('sesion', fn ($q) => $q->where('paciente_id', $pacienteId)->whereDate('fecha', $hoy))->exists()
            || Programa::where('paciente_id', $pacienteId)->where('autor_id', $usuario->id)->exists()
            || HcDocumento::where('paciente_id', $pacienteId)->where('tipo', HcDocumento::TIPO_VALORACION_AREA)
                ->where('autor_id', $usuario->id)->exists();
    }

    public static function puedeVer(User $usuario, Paciente|int $paciente): bool
    {
        if (! AlcancePacientes::puedeVer($usuario, $paciente)) {
            return false;
        }
        $id = $paciente instanceof Paciente ? $paciente->id : $paciente;

        return ! self::esProfesional($usuario) || self::aCargo($usuario, $id);
    }

    public static function exigir(User $usuario, Paciente|int $paciente): void
    {
        if (! self::puedeVer($usuario, $paciente)) {
            abort(404, 'Paciente no encontrado.');
        }
    }
}
