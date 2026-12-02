<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro de un consentimiento: firmado (con imagen de firma cifrada y PDF), no firmado (opcion "NO FIRMA" de F1)
 * o revocado. Inmutable salvo la revocacion de uno firmado. Nunca se borra.
 */
class ConsentimientoFirmado extends Model
{
    use Auditable;

    public const FIRMADO = 'firmado';

    public const NO_FIRMADO = 'no_firmado';

    public const REVOCADO = 'revocado';

    public const FIRMANTE_PACIENTE = 'paciente';

    public const FIRMANTE_RESPONSABLE = 'responsable';

    /** Unicos campos que puede cambiar la revocacion. */
    private const CAMPOS_REVOCACION = ['estado', 'revocado_at', 'motivo_revocacion', 'revocado_por', 'updated_at'];

    protected $table = 'consentimientos_firmados';

    protected $fillable = [
        'paciente_id', 'episodio_id', 'version_id', 'texto_hash', 'estado', 'firmante_tipo', 'responsable_id',
        'firmante_nombre', 'firmante_documento', 'firmante_parentesco', 'firma_imagen', 'observacion',
        'registrado_at', 'registrado_por', 'pdf_adjunto_id', 'pdf_hash', 'registro_hash',
        'revocado_at', 'motivo_revocacion', 'revocado_por',
    ];

    protected $hidden = ['firma_imagen'];

    protected function casts(): array
    {
        return ['firma_imagen' => 'encrypted', 'registrado_at' => 'datetime', 'revocado_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $c): void {
            $original = $c->getOriginal('estado');
            $cambios = array_keys($c->getDirty());

            // El PDF se adjunta justo despues de crear el registro (una sola vez).
            $soloPdf = array_diff($cambios, ['pdf_adjunto_id', 'pdf_hash', 'updated_at']) === [] && $c->getOriginal('pdf_adjunto_id') === null;
            $revocacion = $original === self::FIRMADO && $c->estado === self::REVOCADO && array_diff($cambios, self::CAMPOS_REVOCACION) === [];

            if (! $soloPdf && ! $revocacion) {
                throw new ReglaNegocioException('El consentimiento registrado no se modifica; solo un consentimiento firmado se puede revocar.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Los consentimientos no se eliminan.'));
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ConsentimientoVersion::class, 'version_id');
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
