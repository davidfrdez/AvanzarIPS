<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Archivo guardado en disco privado (nunca en `public`). La ruta es un nombre aleatorio; el nombre original
 * solo se usa al descargar. Los adjuntos no se borran: al reemplazar uno se apunta al nuevo y el anterior queda.
 */
class Adjunto extends Model
{
    use Auditable;

    protected $table = 'adjuntos';

    protected $fillable = [
        'paciente_id', 'propietario_type', 'propietario_id', 'disco', 'ruta',
        'nombre_original', 'mime', 'tamano', 'hash', 'created_by',
    ];

    protected $hidden = ['disco', 'ruta'];

    protected function casts(): array
    {
        return ['tamano' => 'integer'];
    }

    public function propietario(): MorphTo
    {
        return $this->morphTo();
    }
}
