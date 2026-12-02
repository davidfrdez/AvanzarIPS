<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\SinBorrado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Consultorio de una sede (AGE-04/08). `capacidad_maxima` propia prevalece sobre el parametro general. */
class Consultorio extends Model
{
    use Auditable, SinBorrado;

    protected $table = 'consultorios';

    protected $fillable = ['sede_id', 'nombre', 'capacidad_maxima', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'sede_id' => 'integer', 'capacidad_maxima' => 'integer'];
    }

    public function sede(): BelongsTo
    {
        return $this->belongsTo(Sede::class);
    }
}
