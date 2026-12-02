<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Episodio de atencion por servicio (05-modelo-datos.md 3.9). Varios episodios por paciente sobre la misma HC;
 * a lo sumo uno abierto (activo o en pausa) por servicio. Cerrado es definitivo: volver = episodio nuevo (PAC-05).
 */
class Episodio extends Model
{
    use Auditable;

    public const SERVICIO_REHABILITACION = 'rehabilitacion';

    public const SERVICIO_CONSULTA_EXTERNA = 'consulta_externa';

    public const SERVICIOS = [self::SERVICIO_REHABILITACION, self::SERVICIO_CONSULTA_EXTERNA];

    public const ESTADO_ACTIVO = 'activo';

    public const ESTADO_EN_PAUSA = 'en_pausa';

    public const ESTADO_CERRADO = 'cerrado';

    public const ESTADOS = [self::ESTADO_ACTIVO, self::ESTADO_EN_PAUSA, self::ESTADO_CERRADO];

    protected $table = 'episodios';

    protected $fillable = [
        'paciente_id', 'ingreso_id', 'servicio', 'estado', 'abierto_at', 'cerrado_at',
        'motivo_cierre', 'origen_episodio_id', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['abierto_at' => 'datetime', 'cerrado_at' => 'datetime'];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function ingreso(): BelongsTo
    {
        return $this->belongsTo(Ingreso::class);
    }

    public function origen(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origen_episodio_id');
    }

    public function estaAbierto(): bool
    {
        return $this->estado !== self::ESTADO_CERRADO;
    }
}
