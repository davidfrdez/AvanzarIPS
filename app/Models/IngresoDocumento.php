<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item del checklist de un ingreso: SI / NO / NA (F1) y adjunto opcional. */
class IngresoDocumento extends Model
{
    use Auditable;

    public const ESTADOS = ['SI', 'NO', 'NA'];

    protected $table = 'ingreso_documentos';

    protected $fillable = ['ingreso_id', 'documento_ingreso_id', 'estado', 'adjunto_id', 'observacion', 'updated_by'];

    public function ingreso(): BelongsTo
    {
        return $this->belongsTo(Ingreso::class);
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(DocumentoIngreso::class, 'documento_ingreso_id');
    }

    public function adjunto(): BelongsTo
    {
        return $this->belongsTo(Adjunto::class);
    }

    /** Auditable usa paciente_id; este modelo lo obtiene del ingreso. */
    public function getPacienteIdAttribute(): ?int
    {
        return $this->ingreso?->paciente_id;
    }
}
