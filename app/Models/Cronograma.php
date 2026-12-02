<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Cronograma mensual de asistencia de un episodio (AGE-01/02). Genera las sesiones del mes. No se borra. */
class Cronograma extends Model
{
    use Auditable;

    protected $table = 'cronogramas';

    protected $fillable = [
        'paciente_id', 'episodio_id', 'anio', 'mes', 'dias', 'hora_inicio', 'sesiones_por_dia', 'observaciones', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'dias' => 'array', 'anio' => 'integer', 'mes' => 'integer', 'sesiones_por_dia' => 'integer',
            'paciente_id' => 'integer', 'episodio_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new ReglaNegocioException('Los cronogramas no se eliminan.'));
    }

    public function sesiones(): HasMany
    {
        return $this->hasMany(Sesion::class)->orderBy('fecha')->orderBy('hora_inicio');
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function episodio(): BelongsTo
    {
        return $this->belongsTo(Episodio::class);
    }
}
