<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Cita de consulta externa (AGE-11). Los cambios de estado los hace el servicio; una cita nunca se borra y en
 * estado final ya no cambia. La consulta es un documento de la HC enlazado por `hc_documento_id`.
 */
class CitaConsulta extends Model
{
    use Auditable;

    public const PROGRAMADA = 'programada';

    public const CONFIRMADA = 'confirmada';

    public const ATENDIDA = 'atendida';

    public const NO_ASISTIO = 'no_asistio';

    public const CANCELADA = 'cancelada';

    public const REPROGRAMADA = 'reprogramada';

    /** Estados en que la cita ocupa la agenda. */
    public const VIGENTES = [self::PROGRAMADA, self::CONFIRMADA, self::ATENDIDA];

    /** Estados en que la cita aun puede cambiar. */
    public const ABIERTAS = [self::PROGRAMADA, self::CONFIRMADA];

    public const FINALES = [self::ATENDIDA, self::NO_ASISTIO, self::CANCELADA, self::REPROGRAMADA];

    protected $table = 'citas_consulta';

    protected $fillable = [
        'paciente_id', 'episodio_id', 'sede_id', 'especialista_id', 'especialidad_id', 'fecha', 'hora_inicio', 'hora_fin',
        'motivo', 'estado', 'motivo_estado', 'confirmada_at', 'reprogramada_de_id', 'hc_documento_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'fecha' => 'date', 'confirmada_at' => 'datetime', 'paciente_id' => 'integer', 'episodio_id' => 'integer',
            'sede_id' => 'integer', 'especialista_id' => 'integer', 'especialidad_id' => 'integer',
            'reprogramada_de_id' => 'integer', 'hc_documento_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $c): void {
            if (in_array($c->getOriginal('estado'), self::FINALES, true)) {
                throw new ReglaNegocioException('La cita ya esta cerrada ('.$c->getOriginal('estado').') y no cambia.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Las citas no se eliminan: se cancelan o reprograman.'));
    }

    public function inicioAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->fecha->toDateString().' '.$this->hora_inicio);
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function especialista(): BelongsTo
    {
        return $this->belongsTo(User::class, 'especialista_id');
    }

    public function especialidad(): BelongsTo
    {
        return $this->belongsTo(Especialidad::class);
    }

    public function documento(): BelongsTo
    {
        return $this->belongsTo(HcDocumento::class, 'hc_documento_id');
    }

    public function control(): HasOne
    {
        return $this->hasOne(ControlConsulta::class, 'cita_origen_id');
    }
}
