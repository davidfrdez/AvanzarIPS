<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Documento clinico de la HC. Un borrador lo edita solo su autor; firmado es inmutable (HC-03): cualquier
 * intento de cambio a nivel de modelo lanza error, y las correcciones van por notas de aclaracion.
 */
class HcDocumento extends Model
{
    use Auditable;

    public const BORRADOR = 'borrador';

    public const FIRMADO = 'firmado';

    public const TIPO_INGRESO_CLINICO = 'ingreso_clinico';

    /** Valoracion inicial por area (REH-01): exige `area_id` y es una por episodio y area. */
    public const TIPO_VALORACION_AREA = 'valoracion_area';

    /** Consulta externa (CEX-01/02, 4c.2): nace solo desde una cita (`citas_consulta.hc_documento_id`). */
    public const TIPO_CONSULTA_EXTERNA = 'consulta_externa';

    protected $table = 'hc_documentos';

    protected $fillable = [
        'historia_clinica_id', 'paciente_id', 'episodio_id', 'area_id', 'formato_version_id', 'tipo', 'autor_id',
        'estado', 'contenido', 'firmado_at', 'sello', 'firma_hash',
    ];

    protected function casts(): array
    {
        return ['contenido' => 'array', 'sello' => 'array', 'firmado_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $d): void {
            if ($d->getOriginal('estado') === self::FIRMADO) {
                throw new ReglaNegocioException('El documento esta firmado y no se puede modificar. Use una nota de aclaracion.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Los documentos de la historia clinica no se eliminan.'));
    }

    public function historiaClinica(): BelongsTo
    {
        return $this->belongsTo(HistoriaClinica::class);
    }

    public function formatoVersion(): BelongsTo
    {
        return $this->belongsTo(FormatoVersion::class);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(Episodio::class);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaIntervencion::class, 'area_id');
    }

    public function aclaraciones(): HasMany
    {
        return $this->hasMany(HcNotaAclaracion::class)->orderBy('firmado_at');
    }

    public function estaFirmado(): bool
    {
        return $this->estado === self::FIRMADO;
    }
}
