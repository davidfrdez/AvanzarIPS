<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acceso de un usuario del portal (rol Portal) a un paciente (Etapa 5, E1). responsable_id nulo = el propio
 * paciente adulto. No se borra: se revoca con motivo, y un acceso revocado no cambia.
 */
class PortalAcceso extends Model
{
    use Auditable;

    public const INVITADO = 'invitado';

    public const ACTIVO = 'activo';

    public const REVOCADO = 'revocado';

    protected $table = 'portal_accesos';

    protected $fillable = [
        'usuario_id', 'paciente_id', 'responsable_id', 'estado', 'invitado_por', 'invitado_at', 'activado_at',
        'revocado_por', 'revocado_at', 'motivo_revocacion',
    ];

    protected function casts(): array
    {
        return [
            'invitado_at' => 'datetime', 'activado_at' => 'datetime', 'revocado_at' => 'datetime',
            'usuario_id' => 'integer', 'paciente_id' => 'integer', 'responsable_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $a): void {
            if ($a->getOriginal('estado') === self::REVOCADO) {
                throw new ReglaNegocioException('El acceso al portal ya fue revocado y no cambia.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Los accesos al portal no se eliminan: se revocan con motivo.'));
    }

    /**
     * Accesos que dan lectura hoy: activos y, si son de un responsable, con el responsable aun activo
     * (un responsable desactivado en la ficha pierde el portal sin otro paso).
     */
    public function scopeVigentes(Builder $q): Builder
    {
        return $q->where('estado', self::ACTIVO)
            ->where(fn ($w) => $w->whereNull('responsable_id')->orWhereHas('responsable', fn ($r) => $r->where('activo', true)));
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Responsable::class);
    }
}
