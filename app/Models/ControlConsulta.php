<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Control sugerido al cerrar una consulta externa (CEX-01). No se agenda solo; Admision lo agenda o lo descarta. */
class ControlConsulta extends Model
{
    use Auditable;

    public const PENDIENTE = 'pendiente';

    public const AGENDADO = 'agendado';

    public const DESCARTADO = 'descartado';

    protected $table = 'controles_consulta';

    protected $fillable = [
        'paciente_id', 'episodio_id', 'cita_origen_id', 'especialista_id', 'fecha_sugerida', 'nota', 'estado',
        'cita_agendada_id', 'motivo_descarte', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'fecha_sugerida' => 'date', 'paciente_id' => 'integer', 'episodio_id' => 'integer', 'cita_origen_id' => 'integer',
            'especialista_id' => 'integer', 'cita_agendada_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $c): void {
            if ($c->getOriginal('estado') !== self::PENDIENTE) {
                throw new ReglaNegocioException('El control ya fue '.$c->getOriginal('estado').' y no cambia.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Los controles no se eliminan: se descartan con motivo.'));
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function especialista(): BelongsTo
    {
        return $this->belongsTo(User::class, 'especialista_id');
    }
}
