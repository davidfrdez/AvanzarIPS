<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Sesion de rehabilitacion. Los cambios de estado los hace el servicio; una sesion nunca se borra.
 * Estados de 4b.4: programada, cancelada y reprogramada. Los de check-in, atencion y evolucion se usan desde 4b.5.
 */
class Sesion extends Model
{
    use Auditable;

    public const PROGRAMADA = 'programada';

    public const PRESENTE = 'presente';

    public const EN_CURSO = 'en_curso';

    public const ATENDIDA = 'atendida';

    public const NO_ASISTIO = 'no_asistio';

    public const CANCELADA = 'cancelada';

    public const REPROGRAMADA = 'reprogramada';

    /** Estados que cuentan como sesion vigente del cronograma (no anulada). */
    public const VIGENTES = [self::PROGRAMADA, self::PRESENTE, self::EN_CURSO, self::ATENDIDA, self::NO_ASISTIO];

    /** Estados finales: ya no cambian. */
    public const FINALES = [self::ATENDIDA, self::NO_ASISTIO, self::CANCELADA, self::REPROGRAMADA];

    protected $table = 'sesiones';

    protected $fillable = [
        'cronograma_id', 'paciente_id', 'episodio_id', 'sede_id', 'fecha', 'hora_inicio', 'hora_fin', 'estado', 'motivo',
        'reprogramada_de_id', 'created_by', 'llegada_at', 'llegada_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date', 'cronograma_id' => 'integer', 'paciente_id' => 'integer', 'episodio_id' => 'integer',
            'sede_id' => 'integer', 'reprogramada_de_id' => 'integer', 'llegada_at' => 'datetime', 'llegada_por' => 'integer',
        ];
    }

    public function asignacion(): HasOne
    {
        return $this->hasOne(Asignacion::class);
    }

    /** Momento de fin de la sesion (fecha + hora_fin). */
    public function finAt(): \Carbon\CarbonImmutable
    {
        return \Carbon\CarbonImmutable::parse($this->fecha->toDateString().' '.$this->hora_fin);
    }

    protected static function booted(): void
    {
        static::updating(function (self $s): void {
            if (in_array($s->getOriginal('estado'), self::FINALES, true)) {
                throw new ReglaNegocioException('La sesion ya esta cerrada ('.$s->getOriginal('estado').') y no cambia.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Las sesiones no se eliminan: se cancelan o reprograman.'));
    }

    public function cronograma(): BelongsTo
    {
        return $this->belongsTo(Cronograma::class);
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }
}
