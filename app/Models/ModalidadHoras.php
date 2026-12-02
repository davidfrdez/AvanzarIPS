<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\SinBorrado;
use Illuminate\Database\Eloquent\Model;

/** Modalidad de horas al mes (AGE-01, N5, decision 49). Editable sin codigo. */
class ModalidadHoras extends Model
{
    use Auditable, SinBorrado;

    protected $table = 'modalidades_horas';

    protected $fillable = ['horas_mes', 'nombre', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'horas_mes' => 'integer'];
    }
}
