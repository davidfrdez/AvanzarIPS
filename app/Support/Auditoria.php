<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AccionAuditoria;
use App\Models\AuditoriaCambio;
use Illuminate\Support\Facades\Auth;

/**
 * Punto unico de escritura de auditoria (reemplaza el uso paralelo de activitylog y registros manuales).
 *
 * Regla: el detalle NUNCA lleva datos personales ni hashes. Solo se guarda el valor de los campos de la
 * lista blanca VALORES_PERMITIDOS (estados, ids, banderas); del resto se registra unicamente el nombre del campo.
 */
final class Auditoria
{
    /** Campos cuyo valor puede quedar en la auditoria (no son datos personales). */
    public const VALORES_PERMITIDOS = [
        'esta_activo', 'activo', 'rol_id', 'especialidad_id', 'estado', 'estado_consentimiento',
        'tipo_documento', 'sexo', 'eps_id', 'sede_id', 'deleted_at', 'paciente_id', 'medico_id',
        'profesional_id', 'usuario_id', 'objetivo_id', 'actividad_id', 'respuesta_id', 'programada_para',
        'debe_cambiar_clave', 'acceso_expira_at', 'es_provisional',
        'documento_provisional', 'es_firmante', 'created_by', 'updated_by',
        'servicio', 'servicio_destino', 'ingreso_id', 'origen_episodio_id', 'documento_ingreso_id', 'adjunto_id',
        'propietario_type', 'propietario_id', 'mime', 'tamano',
    ];

    /**
     * @param  array<string, mixed>  $detalles  se guarda tal cual: el llamador es responsable de no incluir PII
     */
    public static function registrar(
        AccionAuditoria|string $accion,
        string $recurso,
        int $registroId = 0,
        array $detalles = [],
        ?int $pacienteId = null,
        ?int $usuarioId = null,
    ): void {
        $request = request();

        AuditoriaCambio::create([
            'usuario_id' => $usuarioId ?? Auth::id(),
            'accion' => $accion instanceof AccionAuditoria ? $accion->value : $accion,
            'nombre_tabla' => $recurso,
            'registro_id' => $registroId,
            'paciente_id' => $pacienteId,
            'detalles' => json_encode($detalles, JSON_UNESCAPED_UNICODE),
            'ip' => $request?->ip(),
            'user_agent' => substr((string) ($request?->userAgent() ?? ''), 0, 500),
        ]);
    }

    /**
     * Convierte cambios de un modelo en un detalle sin PII.
     *
     * @param  array<string, mixed>  $nuevos  atributos nuevos (o dirty)
     * @param  array<string, mixed>  $anteriores  atributos originales (solo para ediciones)
     * @return array{campos: list<string>, valores: array<string, mixed>}
     */
    public static function detalleDeCambios(array $nuevos, array $anteriores = []): array
    {
        // 'password' SI queda como nombre de campo (evidencia de que se cambio la clave); su valor nunca se guarda
        // porque no esta en VALORES_PERMITIDOS.
        $ocultos = ['remember_token', 'updated_at', 'created_at'];
        $campos = array_values(array_diff(array_keys($nuevos), $ocultos));

        $valores = [];
        foreach ($campos as $campo) {
            if (in_array($campo, self::VALORES_PERMITIDOS, true)) {
                $valores[$campo] = $anteriores
                    ? ['antes' => $anteriores[$campo] ?? null, 'despues' => $nuevos[$campo]]
                    : $nuevos[$campo];
            }
        }

        return ['campos' => $campos, 'valores' => $valores];
    }
}
