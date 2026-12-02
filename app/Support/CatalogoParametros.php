<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Definicion de los parametros editables sin despliegue (ADM-07).
 * Cada uno: tipo, rango, valor por defecto, grupo y descripcion. El valor vigente vive en la
 * tabla `parametros`; si no hay fila se usa `defecto` (o el valor de config/seguridad.php).
 * Los marcados PENDIENTE dependen de una respuesta del cliente (ver 10-pendientes-validacion.md).
 */
final class CatalogoParametros
{
    /** @var array<string, array{tipo: string, min: int, max: int, defecto: int, grupo: string, descripcion: string}> */
    public const DEFINICION = [
        'seguridad.max_intentos' => ['tipo' => 'int', 'min' => 3, 'max' => 20, 'defecto' => 5, 'grupo' => 'seguridad', 'descripcion' => 'Intentos fallidos de login antes de bloquear la cuenta'],
        'seguridad.bloqueo_minutos' => ['tipo' => 'int', 'min' => 1, 'max' => 1440, 'defecto' => 15, 'grupo' => 'seguridad', 'descripcion' => 'Minutos de bloqueo tras exceder los intentos'],
        'seguridad.inactividad_minutos' => ['tipo' => 'int', 'min' => 5, 'max' => 240, 'defecto' => 15, 'grupo' => 'seguridad', 'descripcion' => 'Minutos de inactividad antes de cerrar la sesion'],
        'seguridad.token_expira_minutos' => ['tipo' => 'int', 'min' => 15, 'max' => 1440, 'defecto' => 480, 'grupo' => 'seguridad', 'descripcion' => 'Vida maxima de una sesion en minutos'],
        'seguridad.otp_minutos' => ['tipo' => 'int', 'min' => 1, 'max' => 60, 'defecto' => 5, 'grupo' => 'seguridad', 'descripcion' => 'Minutos de validez del codigo de recuperacion'],
        'seguridad.otp_max_intentos' => ['tipo' => 'int', 'min' => 1, 'max' => 10, 'defecto' => 5, 'grupo' => 'seguridad', 'descripcion' => 'Intentos permitidos del codigo de recuperacion'],
        'agenda.duracion_sesion_min' => ['tipo' => 'int', 'min' => 15, 'max' => 120, 'defecto' => 45, 'grupo' => 'agenda', 'descripcion' => 'Duracion de una sesion de rehabilitacion (minutos)'],
        'agenda.minutos_habilitacion_evolucion' => ['tipo' => 'int', 'min' => 0, 'max' => 45, 'defecto' => 15, 'grupo' => 'agenda', 'descripcion' => 'PENDIENTE N7 (5 o 15): minutos antes del fin de la sesion en que se habilita la evolucion'],
        'agenda.capacidad_consultorio_min' => ['tipo' => 'int', 'min' => 1, 'max' => 20, 'defecto' => 3, 'grupo' => 'agenda', 'descripcion' => 'Pacientes minimos por consultorio'],
        'agenda.capacidad_consultorio_max' => ['tipo' => 'int', 'min' => 1, 'max' => 20, 'defecto' => 7, 'grupo' => 'agenda', 'descripcion' => 'Pacientes maximos recomendados por consultorio'],
        'agenda.intervalo_actualizacion_seg' => ['tipo' => 'int', 'min' => 10, 'max' => 120, 'defecto' => 20, 'grupo' => 'agenda', 'descripcion' => 'Cada cuantos segundos se actualizan el tablero de asignacion y la agenda del profesional'],
        'rehabilitacion.max_sesiones_consecutivas_objetivo' => ['tipo' => 'int', 'min' => 1, 'max' => 10, 'defecto' => 2, 'grupo' => 'rehabilitacion', 'descripcion' => 'PENDIENTE N6 (SRS 3, reunion 2): evoluciones firmadas seguidas en que puede repetirse un objetivo del mismo paciente y area'],
        'rehabilitacion.meses_revision_programa' => ['tipo' => 'int', 'min' => 1, 'max' => 24, 'defecto' => 6, 'grupo' => 'rehabilitacion', 'descripcion' => 'Meses desde la firma hasta la revision sugerida del programa (reunion 2: ~6 meses)'],
        'rehabilitacion.max_objetivos_por_area' =>['tipo' => 'int', 'min' => 1, 'max' => 10, 'defecto' => 4, 'grupo' => 'rehabilitacion', 'descripcion' => 'Objetivos maximos por area en el programa de un paciente'],
        'consulta.duracion_cita_min' => ['tipo' => 'int', 'min' => 10, 'max' => 120, 'defecto' => 30, 'grupo' => 'consulta', 'descripcion' => 'A VALIDAR (4c.1): duracion de una cita de consulta externa (minutos)'],
        'consulta.meses_control_sugerido' => ['tipo' => 'int', 'min' => 1, 'max' => 12, 'defecto' => 3, 'grupo' => 'consulta', 'descripcion' => 'A VALIDAR (reunion 2: controles cada 3 a 6 meses): meses desde la consulta hasta el control sugerido'],
        'portal.invitacion_horas' => ['tipo' => 'int', 'min' => 1, 'max' => 168, 'defecto' => 72, 'grupo' => 'portal', 'descripcion' => 'A VALIDAR (Etapa 5): horas de validez del codigo de invitacion al portal'],
        'pqrs.dias_habiles_respuesta' => ['tipo' => 'int', 'min' => 1, 'max' => 30, 'defecto' => 15, 'grupo' => 'portal', 'descripcion' => 'A VALIDAR juridicamente (Etapa 5): dias habiles (lunes a viernes, sin festivos A13) para responder una PQRS'],
        'consentimientos.edad_mayoria' => ['tipo' => 'int', 'min' => 14, 'max' => 21, 'defecto' => 18, 'grupo' => 'consentimientos', 'descripcion' => 'A VALIDAR (PAC-08): edad desde la cual el paciente firma sus consentimientos; por debajo firma su responsable'],
    ];
}
