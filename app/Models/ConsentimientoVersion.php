<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Version del texto de un consentimiento. Publicada = texto fijo (los firmados la referencian). Nunca se borra. */
class ConsentimientoVersion extends Model
{
    use Auditable;

    public const BORRADOR = 'borrador';

    public const PUBLICADA = 'publicada';

    public const RETIRADA = 'retirada';

    protected $table = 'consentimiento_versiones';

    protected $fillable = ['plantilla_id', 'version', 'texto', 'texto_hash', 'estado', 'publicada_at', 'publicada_por', 'created_by'];

    protected function casts(): array
    {
        return ['publicada_at' => 'datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $v): void {
            if ($v->getOriginal('estado') !== null && $v->getOriginal('estado') !== self::BORRADOR && $v->isDirty('texto')) {
                throw new ReglaNegocioException('Una version publicada o retirada no se modifica; cree una version nueva.');
            }
            if ($v->isDirty('texto')) {
                $v->texto_hash = hash('sha256', (string) $v->texto);
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Las versiones de consentimiento no se eliminan.'));
    }

    public function plantilla(): BelongsTo
    {
        return $this->belongsTo(ConsentimientoPlantilla::class, 'plantilla_id');
    }
}
