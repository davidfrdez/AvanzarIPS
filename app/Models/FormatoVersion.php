<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Version de un formato. Solo un borrador se edita. Una version publicada no cambia su esquema (los documentos
 * firmados la referencian); solo puede pasar a retirada. Nunca se borra.
 */
class FormatoVersion extends Model
{
    use Auditable;

    public const BORRADOR = 'borrador';

    public const PUBLICADA = 'publicada';

    public const RETIRADA = 'retirada';

    protected $table = 'formato_versiones';

    protected $fillable = ['formato_id', 'version', 'esquema', 'estado', 'publicada_at', 'publicada_por', 'created_by'];

    protected function casts(): array
    {
        return ['esquema' => 'array', 'publicada_at' => 'datetime', 'version' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(function (self $v): void {
            if ($v->getOriginal('estado') !== self::BORRADOR && $v->isDirty('esquema')) {
                throw new ReglaNegocioException('Una version publicada o retirada no se modifica; cree una version nueva.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Las versiones de formato no se eliminan.'));
    }

    public function formato(): BelongsTo
    {
        return $this->belongsTo(Formato::class);
    }
}
