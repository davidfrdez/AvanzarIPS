<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Firma del profesional (HC-06): reautenticacion con su contrasena y sello con nombre, documento, profesion,
 * rol y fecha-hora. La usan los documentos de HC, las notas de aclaracion y las escalas.
 */
final class FirmaClinica
{
    /** @return array{nombre: string, documento: string, profesion: string, rol: ?string, usuario_id: int, fecha_hora: string} */
    public static function sello(User $usuario): array
    {
        if (blank($usuario->documento_identidad) || blank($usuario->profesion)) {
            throw new ReglaNegocioException('Para firmar, su usuario debe tener documento de identidad y profesion registrados. Solicitelo al administrador.');
        }

        return [
            'nombre' => (string) $usuario->nombre,
            'documento' => (string) $usuario->documento_identidad,
            'profesion' => (string) $usuario->profesion,
            'rol' => $usuario->rol?->nombre,
            'usuario_id' => (int) $usuario->id,
            'fecha_hora' => now()->toIso8601String(),
        ];
    }

    /** Verifica la contrasena; si falla, deja un FIRMA_FALLIDA en la auditoria y responde 422 en `password`. */
    public static function verificarClave(User $usuario, string $clave, string $recurso, int $registroId, ?int $pacienteId): void
    {
        if (! Hash::check($clave, (string) $usuario->getAuthPassword())) {
            Auditoria::registrar(AccionAuditoria::FIRMA_FALLIDA, $recurso, $registroId, [], $pacienteId);

            throw ValidationException::withMessages(['password' => 'Contrasena incorrecta.']);
        }
    }
}
