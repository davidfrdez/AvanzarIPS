<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

/** Catalogo del checklist de documentos recibidos en el ingreso (F1, PAC-03). Se desactiva, no se borra. */
class DocumentoIngreso extends Model
{
    use Auditable;

    protected $table = 'documentos_ingreso';

    protected $fillable = ['codigo', 'nombre', 'orden', 'activo'];

    protected function casts(): array
    {
        return ['activo' => 'boolean', 'orden' => 'integer'];
    }
}
