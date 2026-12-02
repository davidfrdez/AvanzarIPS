<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Nota de aclaracion sobre un documento firmado (HC-03). Se crea firmada y no cambia nunca. */
class HcNotaAclaracion extends Model
{
    use Auditable;

    protected $table = 'hc_notas_aclaracion';

    protected $fillable = ['hc_documento_id', 'paciente_id', 'autor_id', 'texto', 'firmado_at', 'sello', 'firma_hash'];

    protected function casts(): array
    {
        return ['sello' => 'array', 'firmado_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new ReglaNegocioException('Las notas de aclaracion no se modifican.'));
        static::deleting(fn () => throw new ReglaNegocioException('Las notas de aclaracion no se eliminan.'));
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(HcDocumento::class, 'hc_documento_id');
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
