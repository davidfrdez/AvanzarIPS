<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Autorizacion de horas de la EPS para un episodio de rehabilitacion. Se anula con motivo; nunca se borra. */
class Autorizacion extends Model
{
    use Auditable;

    public const ACTIVA = 'activa';

    public const ANULADA = 'anulada';

    protected $table = 'autorizaciones';

    protected $fillable = [
        'paciente_id', 'episodio_id', 'eps_id', 'numero', 'horas_autorizadas', 'cups', 'vigencia_desde',
        'vigencia_hasta', 'observaciones', 'estado', 'motivo_anulacion', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'vigencia_desde' => 'date', 'vigencia_hasta' => 'date', 'horas_autorizadas' => 'integer',
            'paciente_id' => 'integer', 'episodio_id' => 'integer', 'eps_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $a): void {
            if ($a->getOriginal('estado') === self::ANULADA) {
                throw new ReglaNegocioException('La autorizacion esta anulada y no se modifica.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Las autorizaciones no se eliminan: se anulan con motivo.'));
    }

    public function eps(): BelongsTo
    {
        return $this->belongsTo(Eps::class);
    }
}
