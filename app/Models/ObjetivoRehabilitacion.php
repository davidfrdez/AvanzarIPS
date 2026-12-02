<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\SinBorrado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Objetivo terapeutico del catalogo (REH-02, F2). Clave unica (area_id, codigo).
 * Se crea, edita, reordena, reasigna de area y desactiva; nunca se borra.
 */
class ObjetivoRehabilitacion extends Model
{
    use Auditable, SinBorrado;

    protected $table = 'objetivos_rehabilitacion';

    protected $fillable = ['area_id', 'codigo', 'descripcion', 'marca', 'orden', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'orden' => 'integer', 'area_id' => 'integer'];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(AreaIntervencion::class, 'area_id');
    }
}
