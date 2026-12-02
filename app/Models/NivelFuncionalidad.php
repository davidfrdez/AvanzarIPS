<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\SinBorrado;
use Illuminate\Database\Eloquent\Model;

/** Nivel de funcionalidad del programa (REH-06, hoja FUNCIONALIDAD de F2). */
class NivelFuncionalidad extends Model
{
    use Auditable, SinBorrado;

    protected $table = 'niveles_funcionalidad';

    protected $fillable = ['nombre', 'orden', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'orden' => 'integer'];
    }
}
