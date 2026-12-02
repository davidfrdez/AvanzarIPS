<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\SinBorrado;
use Illuminate\Database\Eloquent\Model;

/** Canal de aprendizaje del programa (REH-06, hoja CANAL de F2). */
class CanalAprendizaje extends Model
{
    use Auditable, SinBorrado;

    protected $table = 'canales_aprendizaje';

    protected $fillable = ['nombre', 'descripcion', 'orden', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'orden' => 'integer'];
    }
}
