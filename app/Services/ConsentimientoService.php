<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\ReglaNegocioException;
use App\Models\Adjunto;
use App\Models\ConsentimientoFirmado;
use App\Models\ConsentimientoPlantilla;
use App\Models\Episodio;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\Responsable;
use App\Models\User;
use App\Support\Parametros;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Registro de consentimientos (HC-04/05, PAC-08).
 * - Solo con una version publicada de la plantilla (N10: no hay textos inventados).
 * - Menor de edad (parametro `consentimientos.edad_mayoria`): firma un responsable activo marcado como firmante.
 * - Firma manuscrita en tablet = PNG; se guarda cifrado. "No firma" (F1) se registra con su motivo.
 * - Se genera un PDF con el texto exacto de la version, el firmante y la firma; se guarda con su hash.
 * - Un consentimiento firmado vigente por plantilla; solo se puede revocar (queda el historico).
 */
final class ConsentimientoService
{
    public const MAX_FIRMA_BYTES = 200 * 1024;

    public function registrar(Paciente $paciente, User $usuario, array $datos): ConsentimientoFirmado
    {
        $plantilla = ConsentimientoPlantilla::where('codigo', $datos['plantilla'])->where('activo', true)->first()
            ?? throw new ReglaNegocioException('Plantilla de consentimiento no encontrada o inactiva.');
        $version = $plantilla->versionVigente()
            ?? throw new ReglaNegocioException('La plantilla no tiene un texto publicado. El texto vigente lo debe entregar la institucion (N10).');

        if (! Ingreso::where('paciente_id', $paciente->id)->exists()) {
            throw new ReglaNegocioException('El paciente no tiene ingreso administrativo.');
        }

        $episodio = $this->episodio($paciente, $plantilla, $datos['episodio_id'] ?? null);
        $firmante = $this->firmante($paciente, $datos['firmante_tipo'], $datos['responsable_id'] ?? null);

        $firma = $datos['decision'] === 'firma' ? $this->pngDeFirma($datos['firma_png'] ?? null) : null;
        if ($datos['decision'] === 'no_firma' && blank($datos['observacion'] ?? null)) {
            throw ValidationException::withMessages(['observacion' => 'Indique por que no se firma.']);
        }

        return DB::transaction(function () use ($paciente, $usuario, $plantilla, $version, $episodio, $firmante, $firma, $datos): ConsentimientoFirmado {
            $vigente = ConsentimientoFirmado::where('paciente_id', $paciente->id)->where('estado', ConsentimientoFirmado::FIRMADO)
                ->whereIn('version_id', $plantilla->versiones()->select('id'))->lockForUpdate()->exists();
            if ($vigente && $firma !== null) {
                throw new ReglaNegocioException('El paciente ya tiene este consentimiento firmado y vigente. Revoquelo antes de registrar uno nuevo.', 409);
            }

            $ahora = now();
            $registro = [
                'paciente_id' => $paciente->id,
                'episodio_id' => $episodio?->id,
                'version_id' => $version->id,
                'texto_hash' => $version->texto_hash,
                'estado' => $firma !== null ? ConsentimientoFirmado::FIRMADO : ConsentimientoFirmado::NO_FIRMADO,
                'firmante_tipo' => $firmante['tipo'],
                'responsable_id' => $firmante['responsable_id'],
                'firmante_nombre' => $firmante['nombre'],
                'firmante_documento' => $firmante['documento'],
                'firmante_parentesco' => $firmante['parentesco'],
                'observacion' => $datos['observacion'] ?? null,
                'registrado_at' => $ahora,
                'registrado_por' => $usuario->id,
            ];
            $registro['registro_hash'] = hash('sha256', json_encode([
                $registro['paciente_id'], $registro['version_id'], $registro['texto_hash'], $registro['estado'],
                $firmante, $firma !== null ? hash('sha256', $firma) : null, $ahora->toIso8601String(),
            ], JSON_UNESCAPED_UNICODE));

            $consentimiento = ConsentimientoFirmado::create($registro + ['firma_imagen' => $firma !== null ? base64_encode($firma) : null]);

            $this->generarPdf($consentimiento, $paciente, $plantilla->nombre, $version->version, $version->texto, $firma, $usuario);

            return $consentimiento->refresh();
        });
    }

    public function revocar(ConsentimientoFirmado $consentimiento, User $usuario, string $motivo): ConsentimientoFirmado
    {
        if ($consentimiento->estado !== ConsentimientoFirmado::FIRMADO) {
            throw new ReglaNegocioException('Solo se revoca un consentimiento firmado y vigente.');
        }
        $consentimiento->update([
            'estado' => ConsentimientoFirmado::REVOCADO,
            'revocado_at' => now(),
            'motivo_revocacion' => $motivo,
            'revocado_por' => $usuario->id,
        ]);

        return $consentimiento->refresh();
    }

    private function episodio(Paciente $paciente, ConsentimientoPlantilla $plantilla, ?int $episodioId): ?Episodio
    {
        $consulta = Episodio::where('paciente_id', $paciente->id)->where('estado', '!=', Episodio::ESTADO_CERRADO);

        if ($episodioId !== null) {
            $episodio = (clone $consulta)->whereKey($episodioId)->first()
                ?? throw new ReglaNegocioException('El episodio no pertenece al paciente o esta cerrado.');
        } else {
            $episodio = $plantilla->servicio ? (clone $consulta)->where('servicio', $plantilla->servicio)->first() : null;
        }

        if ($plantilla->servicio !== null && $episodio?->servicio !== $plantilla->servicio) {
            throw new ReglaNegocioException('Este consentimiento requiere un episodio abierto del servicio '.$plantilla->servicio.'.');
        }

        return $episodio;
    }

    /** @return array{tipo: string, responsable_id: ?int, nombre: string, documento: ?string, parentesco: ?string} */
    private function firmante(Paciente $paciente, string $tipo, ?int $responsableId): array
    {
        $edad = $paciente->edad();
        $esMenor = $edad === null || $edad < Parametros::int('consentimientos.edad_mayoria');

        if ($tipo === ConsentimientoFirmado::FIRMANTE_PACIENTE) {
            if ($esMenor) {
                throw new ReglaNegocioException('El paciente es menor de edad: debe firmar su responsable (PAC-08).');
            }

            return [
                'tipo' => $tipo, 'responsable_id' => null,
                'nombre' => trim("{$paciente->nombres} {$paciente->apellidos}"),
                'documento' => trim("{$paciente->tipo_documento} {$paciente->cedula}"),
                'parentesco' => null,
            ];
        }

        /** @var Responsable|null $r */
        $r = $responsableId ? $paciente->responsables()->whereKey($responsableId)->where('activo', true)->first() : null;
        if (! $r) {
            throw new ReglaNegocioException('Seleccione un responsable activo del paciente.');
        }
        if ($esMenor && ! $r->es_firmante) {
            throw new ReglaNegocioException('Para un menor de edad firma el responsable marcado como firmante.');
        }

        return [
            'tipo' => $tipo, 'responsable_id' => $r->id, 'nombre' => $r->nombre,
            'documento' => $r->numero_documento ? trim("{$r->tipo_documento} {$r->numero_documento}") : null,
            'parentesco' => $r->parentesco,
        ];
    }

    /** Valida que sea un PNG real ("data:image/png;base64,..." o base64) y devuelve los bytes. */
    private function pngDeFirma(?string $valor): string
    {
        $base64 = preg_replace('#^data:image/png;base64,#', '', (string) $valor);
        $bytes = base64_decode((string) $base64, true);

        $valido = $bytes !== false
            && strlen($bytes) <= self::MAX_FIRMA_BYTES
            && str_starts_with($bytes, "\x89PNG\r\n\x1a\n")
            && ($info = @getimagesizefromstring($bytes)) !== false
            && $info[2] === IMAGETYPE_PNG && $info[0] >= 50 && $info[1] >= 20;

        if (! $valido) {
            throw ValidationException::withMessages(['firma_png' => 'La firma debe ser una imagen PNG valida de hasta 200 KB.']);
        }

        return $bytes;
    }

    private function generarPdf(ConsentimientoFirmado $c, Paciente $paciente, string $nombrePlantilla, int $numeroVersion, string $texto, ?string $firma, User $usuario): void
    {
        $contenido = Pdf::loadView('pdf.consentimiento', [
            'c' => $c, 'paciente' => $paciente, 'plantilla' => $nombrePlantilla, 'version' => $numeroVersion,
            'texto' => $texto, 'firma' => $firma !== null ? base64_encode($firma) : null, 'registrador' => $usuario->nombre,
        ])->output();

        $ruta = 'consentimientos/'.now()->format('Y/m').'/'.Str::uuid()->toString().'.pdf';
        Storage::disk(IngresoService::DISCO)->put($ruta, $contenido);
        $hash = hash('sha256', $contenido);

        $adjunto = Adjunto::create([
            'paciente_id' => $paciente->id,
            'propietario_type' => $c->getMorphClass(),
            'propietario_id' => $c->id,
            'disco' => IngresoService::DISCO,
            'ruta' => $ruta,
            'nombre_original' => 'consentimiento-'.$c->id.'.pdf',
            'mime' => 'application/pdf',
            'tamano' => strlen($contenido),
            'hash' => $hash,
            'created_by' => $usuario->id,
        ]);

        $c->update(['pdf_adjunto_id' => $adjunto->id, 'pdf_hash' => $hash]);
    }
}
