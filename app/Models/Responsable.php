<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Responsable / acudiente del paciente (PAC-08). No se borra: se desactiva. Maximo 2 activos y 1 firmante. */
class Responsable extends Model
{
    use \App\Traits\Auditable;

    public const MAXIMO_ACTIVOS = 2;

    protected $table = 'responsables';

    protected $fillable = [
        'paciente_id', 'nombre', 'parentesco', 'tipo_documento', 'numero_documento',
        'telefono', 'correo', 'es_firmante', 'activo', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['es_firmante' => 'boolean', 'activo' => 'boolean'];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }
}
