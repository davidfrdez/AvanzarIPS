<?php

declare(strict_types=1);

namespace App\Models;

use App\Exceptions\ReglaNegocioException;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * PQRS radicada desde el portal (Etapa 5, E3). Flujo: recibida -> en_tramite -> respondida -> cerrada.
 * La respuesta no cambia una vez enviada; una PQRS cerrada no cambia; nada se borra.
 */
class Pqrs extends Model
{
    use Auditable;

    public const RECIBIDA = 'recibida';

    public const EN_TRAMITE = 'en_tramite';

    public const RESPONDIDA = 'respondida';

    public const CERRADA = 'cerrada';

    public const ABIERTAS = [self::RECIBIDA, self::EN_TRAMITE];

    public const TIPOS = ['peticion', 'queja', 'reclamo', 'sugerencia', 'felicitacion'];

    protected $table = 'pqrs';

    protected $fillable = [
        'radicado', 'tipo', 'paciente_id', 'usuario_id', 'asunto', 'descripcion', 'estado', 'vence_el',
        'tramitada_por', 'tramitada_at', 'nota_tramite', 'respuesta', 'respondida_por', 'respondida_at',
        'cerrada_por', 'cerrada_at',
    ];

    protected function casts(): array
    {
        return [
            'vence_el' => 'date', 'tramitada_at' => 'datetime', 'respondida_at' => 'datetime', 'cerrada_at' => 'datetime',
            'paciente_id' => 'integer', 'usuario_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $p): void {
            if ($p->getOriginal('estado') === self::CERRADA) {
                throw new ReglaNegocioException('La PQRS está cerrada y no cambia.');
            }
            foreach (['radicado', 'tipo', 'paciente_id', 'usuario_id', 'asunto', 'descripcion'] as $campo) {
                if ($p->isDirty($campo)) {
                    throw new ReglaNegocioException('Lo radicado en la PQRS no se modifica.');
                }
            }
            if ($p->getOriginal('respuesta') !== null && $p->isDirty('respuesta')) {
                throw new ReglaNegocioException('La respuesta ya fue enviada y no se modifica.');
            }
        });
        static::deleting(fn () => throw new ReglaNegocioException('Las PQRS no se eliminan.'));
    }

    public function vencida(): bool
    {
        return in_array($this->estado, self::ABIERTAS, true) && $this->vence_el->lt(today());
    }

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }
}
