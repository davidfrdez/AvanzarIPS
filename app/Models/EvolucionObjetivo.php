<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fila de objetivo de una evolucion: copia del objetivo del programa + apoyo, una actividad y logro. */
class EvolucionObjetivo extends Model
{
    use Auditable;

    protected $table = 'evolucion_objetivos';

    protected $fillable = ['evolucion_id', 'programa_objetivo_id', 'objetivo_id', 'codigo', 'descripcion', 'apoyo', 'actividad', 'logro', 'orden'];

    protected function casts(): array
    {
        return ['evolucion_id' => 'integer', 'programa_objetivo_id' => 'integer', 'objetivo_id' => 'integer', 'orden' => 'integer'];
    }

    protected static function booted(): void
    {
        $soloBorrador = function (self $o): void {
            if (Evolucion::whereKey($o->evolucion_id)->value('estado') !== Evolucion::BORRADOR) {
                throw new ReglaNegocioException('Los objetivos de una evolucion firmada no cambian.');
            }
        };
        static::creating($soloBorrador);
        static::updating($soloBorrador);
        static::deleting($soloBorrador);
    }

    public function evolucion(): BelongsTo
    {
        return $this->belongsTo(Evolucion::class);
    }
}
