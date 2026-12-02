<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TipoDocumento extends Model
{
    use \App\Traits\Auditable;

    protected $table = 'tipos_documento';

    protected $fillable = ['codigo', 'nombre', 'es_provisional', 'activo'];

    protected function casts(): array
    {
        return ['es_provisional' => 'boolean', 'activo' => 'boolean'];
    }
}
