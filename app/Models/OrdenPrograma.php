<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Orden de programa de rehabilitacion desde una consulta externa firmada (CEX-03). Pendiente hasta que Admision o
 * Coordinacion abre (o enlaza) el episodio de rehabilitacion; se anula con motivo y nunca se borra.
 */
class OrdenPrograma extends Model
{
    use Auditable;

    public const PENDIENTE = 'pendiente';

    public const ATENDIDA = 'atendida';

    public const ANULADA = 'anulada';

    protected $table = 'ordenes_programa';

    protected $fillable = [
        'paciente_id', 'episodio_origen_id', 'hc_documento_id', 'horas_ordenadas', 'observaciones', 'estado',
        'episodio_destino_id', 'autor_id', 'atendida_por', 'atendida_at', 'anulada_por', 'anulada_at', 'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'atendida_at' => 'datetime', 'anulada_at' => 'datetime', 'horas_ordenadas' => 'integer',
            'paciente_id' => 'integer', 'episodio_origen_id' => 'integer', 'hc_documento_id' => 'integer',
            'episodio_destino_id' => 'integer', 'autor_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $o): void {
            if ($o->getOriginal('estado') !== self::PENDIENTE) {
                throw new ReglaNegocioException('La orden ya esta '.$o->getOriginal('estado').' y no cambia.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Las ordenes no se eliminan: se anulan con motivo.'));
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }
}
