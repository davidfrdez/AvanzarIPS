<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AccionAuditoria;
use App\Exceptions\ReglaNegocioException;
use App\Models\AreaIntervencion;
use App\Models\Episodio;
use App\Models\Formato;
use App\Models\HcDocumento;
use App\Models\HcNotaAclaracion;
use App\Models\HistoriaClinica;
use App\Models\Ingreso;
use App\Models\Paciente;
use App\Models\User;
use App\Support\Auditoria;
use App\Support\EsquemaFormato;
use App\Support\FirmaClinica;
use App\Support\HashFirma;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HC unica (HC-01) y documentos clinicos (HC-02/03/06).
 * - El documento nace en borrador con la version vigente del formato; solo su autor lo edita.
 * - Firmar exige la contrasena del autor (reautenticacion) y estampa un sello con nombre, documento, profesion,
 *   rol y fecha-hora; se guarda un SHA-256 de contenido + sello para verificar integridad.
 * - Firmado = inmutable. Las correcciones son notas de aclaracion, que tambien se firman.
 */
final class HistoriaClinicaService
{
    public function crearDocumento(Paciente $paciente, User $autor, string $formatoCodigo, ?int $episodioId, array $contenido, ?int $areaId = null, bool $desdeCita = false): HcDocumento
    {
        $formato = Formato::where('codigo', $formatoCodigo)->where('activo', true)->first()
            ?? throw new ReglaNegocioException('Formato no encontrado o inactivo.');
        // La consulta externa queda ligada a su cita (4c.2): no se crea suelta desde la HC.
        if ($formato->tipo_documento === HcDocumento::TIPO_CONSULTA_EXTERNA && ! $desdeCita) {
            throw new ReglaNegocioException('La consulta externa se registra desde la cita del especialista.');
        }
        $version = $formato->versionVigente()
            ?? throw new ReglaNegocioException('El formato no tiene una version publicada.');

        if (! Ingreso::where('paciente_id', $paciente->id)->exists()) {
            throw new ReglaNegocioException('El paciente no tiene ingreso administrativo.');
        }

        $episodio = null;
        if ($episodioId !== null) {
            $episodio = Episodio::whereKey($episodioId)->where('paciente_id', $paciente->id)->first()
                ?? throw new ReglaNegocioException('El episodio no pertenece al paciente.');
            if (! $episodio->estaAbierto()) {
                throw new ReglaNegocioException('El episodio esta cerrado.');
            }
        }
        if ($formato->servicio !== null && $episodio?->servicio !== $formato->servicio) {
            throw new ReglaNegocioException('Este formato requiere un episodio abierto del servicio '.$formato->servicio.'.');
        }

        // Valoracion por area (REH-01): exige un area activa; los demas tipos no llevan area.
        $porArea = $formato->tipo_documento === HcDocumento::TIPO_VALORACION_AREA;
        if ($porArea && ($areaId === null || ! AreaIntervencion::whereKey($areaId)->where('activo', true)->exists())) {
            throw ValidationException::withMessages(['area_id' => 'Indique un area de intervencion activa.']);
        }
        if (! $porArea && $areaId !== null) {
            throw ValidationException::withMessages(['area_id' => 'Este formato no se registra por area.']);
        }

        $this->exigirContenido($version->esquema, $contenido, false);

        return DB::transaction(function () use ($paciente, $autor, $formato, $version, $episodio, $contenido, $areaId, $porArea): HcDocumento {
            // Un solo ingreso clinico por paciente (el ingreso administrativo tambien es unico).
            if ($formato->tipo_documento === HcDocumento::TIPO_INGRESO_CLINICO
                && HcDocumento::where('paciente_id', $paciente->id)->where('tipo', HcDocumento::TIPO_INGRESO_CLINICO)->lockForUpdate()->exists()) {
                throw new ReglaNegocioException('El paciente ya tiene historia clinica de ingreso. Use una nota de aclaracion o edite el borrador existente.', 409);
            }
            // Una valoracion inicial por area en cada episodio (borrador o firmada).
            if ($porArea && HcDocumento::where('episodio_id', $episodio->id)->where('tipo', HcDocumento::TIPO_VALORACION_AREA)
                ->where('area_id', $areaId)->lockForUpdate()->exists()) {
                throw new ReglaNegocioException('El episodio ya tiene valoracion inicial de esta area. Use una nota de aclaracion o edite el borrador existente.', 409);
            }

            $hc = HistoriaClinica::firstOrCreate(
                ['paciente_id' => $paciente->id],
                ['abierta_at' => now(), 'created_by' => $autor->id],
            );

            return HcDocumento::create([
                'historia_clinica_id' => $hc->id,
                'paciente_id' => $paciente->id,
                'episodio_id' => $episodio?->id,
                'area_id' => $areaId,
                'formato_version_id' => $version->id,
                'tipo' => $formato->tipo_documento,
                'autor_id' => $autor->id,
                'estado' => HcDocumento::BORRADOR,
                'contenido' => $contenido,
            ]);
        });
    }

    public function actualizarBorrador(HcDocumento $documento, User $autor, array $contenido): HcDocumento
    {
        $this->exigirAutorDeBorrador($documento, $autor);
        $this->exigirContenido($documento->formatoVersion->esquema, $contenido, false);

        $documento->update(['contenido' => $contenido]);

        return $documento->refresh();
    }

    public function firmar(HcDocumento $documento, User $autor, string $clave): HcDocumento
    {
        $this->exigirAutorDeBorrador($documento, $autor);
        $this->exigirContenido($documento->formatoVersion->esquema, $documento->contenido ?? [], true);
        $sello = FirmaClinica::sello($autor);
        FirmaClinica::verificarClave($autor, $clave, 'hc_documentos', $documento->id, $documento->paciente_id);

        return DB::transaction(function () use ($documento, $sello): HcDocumento {
            $documento->update([
                'estado' => HcDocumento::FIRMADO,
                'firmado_at' => $sello['fecha_hora'],
                'sello' => $sello,
                'firma_hash' => self::hashDocumento($documento, $sello),
            ]);
            Auditoria::registrar(AccionAuditoria::FIRMAR, 'hc_documentos', $documento->id, ['tipo' => $documento->tipo], $documento->paciente_id);
            if ($documento->tipo === HcDocumento::TIPO_CONSULTA_EXTERNA) {
                ConsultaExternaService::consultaFirmada($documento);
            }

            return $documento->refresh();
        });
    }

    public function aclarar(HcDocumento $documento, User $autor, string $texto, string $clave): HcNotaAclaracion
    {
        if (! $documento->estaFirmado()) {
            throw new ReglaNegocioException('Las notas de aclaracion son para documentos firmados; un borrador se edita directamente.');
        }
        $sello = FirmaClinica::sello($autor);
        FirmaClinica::verificarClave($autor, $clave, 'hc_notas_aclaracion', $documento->id, $documento->paciente_id);

        return DB::transaction(function () use ($documento, $autor, $texto, $sello): HcNotaAclaracion {
            $nota = HcNotaAclaracion::create([
                'hc_documento_id' => $documento->id,
                'paciente_id' => $documento->paciente_id,
                'autor_id' => $autor->id,
                'texto' => $texto,
                'firmado_at' => $sello['fecha_hora'],
                'sello' => $sello,
                'firma_hash' => HashFirma::de([$documento->id, $documento->firma_hash, $texto, $sello]),
            ]);
            Auditoria::registrar(AccionAuditoria::FIRMAR, 'hc_notas_aclaracion', $nota->id, ['hc_documento_id' => $documento->id], $documento->paciente_id);

            return $nota;
        });
    }

    /** Recalcula el hash de un documento firmado; false si el contenido o el sello no coinciden con la firma. */
    public static function integridadValida(HcDocumento $documento): bool
    {
        return $documento->estaFirmado()
            && HashFirma::coincide($documento->firma_hash, self::partesDocumento($documento, $documento->sello ?? []));
    }

    private static function hashDocumento(HcDocumento $documento, array $sello): string
    {
        return HashFirma::de(self::partesDocumento($documento, $sello));
    }

    private static function partesDocumento(HcDocumento $documento, array $sello): array
    {
        $partes = [
            $documento->id, $documento->paciente_id, $documento->formato_version_id, $documento->tipo,
            $documento->contenido, $sello,
        ];
        // El area entra al hash solo si existe, para que los documentos firmados antes de 4b.2 sigan siendo verificables.
        if ($documento->area_id !== null) {
            $partes[] = ['area_id' => (int) $documento->area_id];
        }

        return $partes;
    }

    private function exigirAutorDeBorrador(HcDocumento $documento, User $autor): void
    {
        if ($documento->estaFirmado()) {
            throw new ReglaNegocioException('El documento esta firmado y no se puede modificar. Use una nota de aclaracion.');
        }
        if ($documento->autor_id !== $autor->id) {
            throw new ReglaNegocioException('Solo el autor puede editar o firmar este borrador.', 403);
        }
    }

    private function exigirContenido(array $esquema, array $contenido, bool $completo): void
    {
        $errores = EsquemaFormato::validarContenido($esquema, $contenido, $completo);
        if ($errores !== []) {
            throw ValidationException::withMessages(collect($errores)->mapWithKeys(fn ($m, $k) => ["contenido.{$k}" => $m])->all());
        }
    }
}
