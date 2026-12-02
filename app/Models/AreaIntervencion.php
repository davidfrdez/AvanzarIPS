<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\SinBorrado;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Area de intervencion de rehabilitacion (REH-03). Ampliable desde la API; se desactiva, no se borra. */
class AreaIntervencion extends Model
{
    use Auditable, SinBorrado;

    protected $table = 'areas_intervencion';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'orden' => 'integer'];
    }

    public function objetivos(): HasMany
    {
        return $this->hasMany(ObjetivoRehabilitacion::class, 'area_id');
    }
}
