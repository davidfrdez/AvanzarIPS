<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Objetivo incluido en un programa. Solo cambia mientras el programa esta en borrador. */
class ProgramaObjetivo extends Model
{
    protected $table = 'programa_objetivos';

    protected $fillable = ['programa_id', 'area_id', 'objetivo_id', 'codigo', 'descripcion', 'orden'];

    protected function casts(): array
    {
        return ['programa_id' => 'integer', 'area_id' => 'integer', 'objetivo_id' => 'integer', 'orden' => 'integer'];
    }

    protected static function booted(): void
    {
        $exigirBorrador = function (self $o): void {
            if (Programa::whereKey($o->programa_id)->value('estado') !== Programa::BORRADOR) {
                throw new ReglaNegocioException('Los objetivos de un programa firmado no se modifican.');
            }
        };
        static::creating($exigirBorrador);
        static::updating($exigirBorrador);
        static::deleting($exigirBorrador);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaIntervencion::class, 'area_id');
    }

    public function objetivo(): BelongsTo
    {
        return $this->belongsTo(ObjetivoRehabilitacion::class, 'objetivo_id');
    }
}
