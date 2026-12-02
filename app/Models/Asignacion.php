<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Asignacion en vivo de una sesion a profesional, consultorio y grupo (AGE-04/05). Se mueve o se retira; no se borra. */
class Asignacion extends Model
{
    use Auditable;

    protected $table = 'asignaciones';

    protected $fillable = ['sesion_id', 'profesional_id', 'consultorio_id', 'grupo', 'asignado_por'];

    protected function casts(): array
    {
        return ['sesion_id' => 'integer', 'profesional_id' => 'integer', 'consultorio_id' => 'integer', 'asignado_por' => 'integer'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new ReglaNegocioException('Las asignaciones no se eliminan: se retiran.'));
    }

    public function sesion(): BelongsTo
    {
        return $this->belongsTo(Sesion::class);
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(User::class, 'profesional_id');
    }

    public function consultorio(): BelongsTo
    {
        return $this->belongsTo(Consultorio::class);
    }
}
