<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Ingreso administrativo (paso 1 de N19; PAC-03/04). Uno por paciente. Sin datos clinicos (PAC-06). */
class Ingreso extends Model
{
    use Auditable;

    public const DESTINO_REHABILITACION = 'rehabilitacion';

    public const DESTINO_CONSULTA_EXTERNA = 'consulta_externa';

    public const DESTINO_AMBOS = 'ambos';

    public const DESTINOS = [self::DESTINO_REHABILITACION, self::DESTINO_CONSULTA_EXTERNA, self::DESTINO_AMBOS];

    /** Valores de F1. */
    public const JORNADAS = ['M', 'T', 'MT'];

    public const DIAS = ['L', 'M', 'X', 'J', 'V'];

    protected $table = 'ingresos';

    protected $fillable = [
        'paciente_id', 'fecha_ingreso', 'servicio_destino', 'motivo_consulta', 'cie10_id', 'diagnostico_orden',
        'horas_ordenadas', 'fecha_orden_medica', 'ips_ordenadora', 'usa_ruta', 'jornada', 'dias',
        'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'fecha_ingreso' => 'datetime',
            'fecha_orden_medica' => 'date',
            'usa_ruta' => 'boolean',
            'horas_ordenadas' => 'integer',
            'dias' => 'array',
        ];
    }

    /** Servicios (episodios) que abre cada destino. */
    public static function serviciosDe(string $destino): array
    {
        return $destino === self::DESTINO_AMBOS
            ? [Episodio::SERVICIO_REHABILITACION, Episodio::SERVICIO_CONSULTA_EXTERNA]
            : [$destino];
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function cie10(): BelongsTo
    {
        return $this->belongsTo(Cie10::class, 'cie10_id');
    }

    public function documentos(): HasMany
    {
        return $this->hasMany(IngresoDocumento::class);
    }

    public function episodios(): HasMany
    {
        return $this->hasMany(Episodio::class);
    }
}
